import { useEffect, useState } from 'react';
import { useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { z } from 'zod';
import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { listDirectorates } from '@/api/users';
import { createDepartment, deleteDepartment, listDepartments, updateDepartment } from '@/api/departments';
import type { DepartmentFormInput } from '@/api/departments';
import { PageHeader } from '@/components/PageHeader';
import { Pager } from '@/components/Pager';
import { usePagination } from '@/hooks/usePagination';
import { Table } from '@/components/Table';
import type { TableColumn } from '@/components/Table';
import { Button } from '@/components/Button';
import { Modal } from '@/components/Modal';
import { FormField } from '@/components/FormField';
import { formatDate } from '@/utils/formatDate';
import { inputClassName } from '@/utils/ui';
import { ActiveInactiveBadge } from '@/features/questions/statusBadge';
import type { Department } from '@/types';

const departmentSchema = z.object({
  directorate_id: z.coerce.number().int().positive('Directorate is required'),
  name: z.string().min(1, 'Name is required'),
  code: z
    .string()
    .min(1, 'Code is required')
    .max(32, 'Code must be 32 characters or fewer'),
  description: z.string().max(1000, 'Description is too long').optional(),
});

// Raw form input in, validated values out (Zod 4 types the two sides separately).
type DepartmentFormFields = z.input<typeof departmentSchema>;
type DepartmentFormValues = z.output<typeof departmentSchema>;

export function DepartmentPage() {
  const queryClient = useQueryClient();
  const [isModalOpen, setIsModalOpen] = useState(false);
  const [editing, setEditing] = useState<Department | null>(null);

  const { listRef, page, setPage, pageSize } = usePagination({ rowHeight: 56 });
  const { data, isLoading } = useQuery({
    queryKey: ['departments', page, pageSize],
    queryFn: () => listDepartments({ page, per_page: pageSize }),
    placeholderData: keepPreviousData,
  });

  const { data: directorates } = useQuery({
    queryKey: ['directorates'],
    queryFn: listDirectorates,
  });

  const {
    register,
    handleSubmit,
    reset,
    formState: { errors },
  } = useForm<DepartmentFormFields, unknown, DepartmentFormValues>({
    resolver: zodResolver(departmentSchema),
    defaultValues: { directorate_id: 0, name: '', code: '', description: '' },
  });

  // Pre-fill the form when the row's Edit button opens the modal.
  useEffect(() => {
    if (editing === null) return;
    reset({
      directorate_id: editing.directorate_id,
      name: editing.name,
      code: editing.code,
      description: editing.description ?? '',
    });
  }, [editing, reset]);

  const closeAndReset = () => {
    setIsModalOpen(false);
    setEditing(null);
    reset();
  };

  const invalidate = () => void queryClient.invalidateQueries({ queryKey: ['departments'] });

  const createMutation = useMutation({
    mutationFn: (values: DepartmentFormInput) => createDepartment(values),
    onSuccess: () => {
      invalidate();
      closeAndReset();
    },
  });

  const updateMutation = useMutation({
    mutationFn: ({ id, values }: { id: number; values: DepartmentFormInput }) =>
      updateDepartment(id, values),
    onSuccess: () => {
      invalidate();
      closeAndReset();
    },
  });

  const deleteMutation = useMutation({
    mutationFn: (id: number) => deleteDepartment(id),
    onSuccess: invalidate,
  });

  const onSubmit = (values: DepartmentFormValues) => {
    const payload: DepartmentFormInput = {
      ...values,
      description: values.description ?? '',
      status: 'active',
    };
    if (editing !== null) {
      updateMutation.mutate({ id: editing.id, values: payload });
    } else {
      createMutation.mutate(payload);
    }
  };

  const startCreate = () => {
    setEditing(null);
    reset();
    setIsModalOpen(true);
  };

  const startEdit = (department: Department) => {
    setEditing(department);
    setIsModalOpen(true);
  };

  const directorateName = (directorateId: number): string =>
    directorates?.find((d) => d.id === directorateId)?.name ?? `#${directorateId}`;

  const columns: TableColumn<Department>[] = [
    { key: 'name', header: 'Name', render: (row) => row.name },
    {
      key: 'directorate',
      header: 'Directorate',
      render: (row) => directorateName(row.directorate_id),
    },
    { key: 'code', header: 'Code', render: (row) => row.code },
    {
      key: 'status',
      header: 'Status',
      render: (row) => <ActiveInactiveBadge status={row.status} />,
    },
    {
      key: 'created_at',
      header: 'Created',
      render: (row) => formatDate(row.created_at),
    },
    {
      key: 'actions',
      header: 'Actions',
      render: (row) => (
        <div className="flex gap-2">
          <Button variant="secondary" onClick={() => startEdit(row)}>
            Edit
          </Button>
          <Button
            variant="danger"
            isLoading={deleteMutation.isPending && deleteMutation.variables === row.id}
            onClick={() => deleteMutation.mutate(row.id)}
          >
            Delete
          </Button>
        </div>
      ),
    },
  ];

  return (
    <div>
      <PageHeader
        title="Departments"
        actions={<Button onClick={startCreate}>New department</Button>}
      />

      <div ref={listRef}>
        <Table
          columns={columns}
          data={data?.data ?? []}
          rowKey={(row) => row.id}
          isLoading={isLoading}
        />
        <Pager page={page} pageSize={pageSize} total={data?.meta.total ?? 0} onPage={setPage} noun="departments" />
      </div>

      <Modal
        isOpen={isModalOpen}
        title={editing !== null ? 'Edit department' : 'Create department'}
        onClose={closeAndReset}
      >
        <form onSubmit={handleSubmit(onSubmit)} className="flex flex-col gap-3" noValidate>
          <FormField
            label="Directorate"
            htmlFor="directorate_id"
            error={errors.directorate_id?.message}
          >
            <select
              id="directorate_id"
              className={inputClassName}
              {...register('directorate_id')}
            >
              <option value={0}>Select a directorate</option>
              {directorates?.map((directorate) => (
                <option key={directorate.id} value={directorate.id}>
                  {directorate.name}
                </option>
              ))}
            </select>
          </FormField>

          <FormField label="Name" htmlFor="name" error={errors.name?.message}>
            <input id="name" className={inputClassName} {...register('name')} />
          </FormField>

          <FormField label="Code" htmlFor="code" error={errors.code?.message}>
            <input id="code" className={inputClassName} {...register('code')} />
          </FormField>

          <FormField
            label="Description"
            htmlFor="description"
            error={errors.description?.message}
          >
            <textarea
              id="description"
              rows={3}
              className={inputClassName}
              {...register('description')}
            />
          </FormField>

          {createMutation.isError || updateMutation.isError ? (
            <p className="text-xs text-red-600" role="alert">
              Saving failed. Check the values (e.g. the code must be unique) and try again.
            </p>
          ) : null}

          <div className="mt-2 flex justify-end gap-2">
            <Button type="button" variant="secondary" onClick={closeAndReset}>
              Cancel
            </Button>
            <Button
              type="submit"
              isLoading={createMutation.isPending || updateMutation.isPending}
            >
              {editing !== null ? 'Save changes' : 'Create department'}
            </Button>
          </div>
        </form>
      </Modal>
    </div>
  );
}

export default DepartmentPage;
