import { useEffect, useState } from 'react';
import { useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { z } from 'zod';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { listDirectorates } from '@/api/users';
import {
  createDepartment,
  deleteDepartment,
  listDepartments,
  updateDepartment,
} from '@/api/departments';
import { Table } from '@/components/Table';
import type { TableColumn } from '@/components/Table';
import { Button } from '@/components/Button';
import { Modal } from '@/components/Modal';
import { FormField } from '@/components/FormField';
import { Badge } from '@/components/Badge';
import { formatDate } from '@/utils/formatDate';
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

type DepartmentFormValues = z.infer<typeof departmentSchema>;

type MutationStatus = 'idle' | 'create' | 'update' | 'delete';

export function DepartmentPage() {
  const queryClient = useQueryClient();
  const [isModalOpen, setIsModalOpen] = useState(false);
  const [editingId, setEditingId] = useState<number | null>(null);
  const [mutation, setMutation] = useState<MutationStatus>('idle');

  const { data, isLoading } = useQuery({
    queryKey: ['departments'],
    queryFn: () => listDepartments({ per_page: 50 }),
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
  } = useForm<DepartmentFormValues>({
    resolver: zodResolver(departmentSchema),
    defaultValues: { directorate_id: 0, name: '', code: '', description: '' },
  });

  // Pre-fill the form when the row's Edit button opens the modal.
  useEffect(() => {
    const editing = data?.data.find((d) => d.id === editingId);
    if (editing) {
      reset({
        directorate_id: editing.directorate_id,
        name: editing.name,
        code: editing.code,
        description: editing.description ?? '',
      });
    }
  }, [editingId, data, reset]);

  const closeAndReset = () => {
    setIsModalOpen(false);
    setEditingId(null);
    reset();
  };

  const invalidate = () => void queryClient.invalidateQueries({ queryKey: ['departments'] });

  const createIt = (values: DepartmentFormValues) => {
    setMutation('create');
    createDepartment({
      ...values,
      description: values.description ?? '',
      status: 'active',
    }).then(() => {
      setMutation('idle');
      closeAndReset();
      invalidate();
    });
  };

  const updateIt = (id: number, values: DepartmentFormValues) => {
    setMutation('update');
    updateDepartment(id, {
      ...values,
      description: values.description ?? '',
      status: 'active',
    }).then(() => {
      setMutation('idle');
      closeAndReset();
      invalidate();
    });
  };

  const onSubmit = (values: DepartmentFormValues) => {
    if (editingId !== null) {
      updateIt(editingId, values);
    } else {
      createIt(values);
    }
  };

  const removeIt = (id: number) => {
    setMutation('delete');
    deleteDepartment(id).then(() => {
      setMutation('idle');
      invalidate();
    });
  };

  const startCreate = () => {
    setEditingId(null);
    reset();
    setIsModalOpen(true);
  };

  const columns: TableColumn<Department>[] = [
    { key: 'name', header: 'Name', render: (row) => row.name },    {
      key: 'directorate',
      header: 'Directorate',
      render: (row) =>
        directorates?.find((d) => d.id === row.directorate_id)?.name ??
        row.directorate_id,
    },
    { key: 'code', header: 'Code', render: (row) => row.code },
    {
      key: 'status',
      header: 'Status',
      render: (row) => (
        <Badge tone={row.status === 'active' ? 'green' : 'gray'}>{row.status}</Badge>
      ),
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
        <>
          <Button
            variant="secondary"
            onClick={() => {
              setEditingId(row.id);
              setIsModalOpen(true);
            }}
          >
            Edit
          </Button>{' '}
          <Button
            variant="danger"
            isLoading={mutation === 'delete'}
            onClick={() => removeIt(row.id)}
          >
            Delete
          </Button>
        </>
      ),
    },
  ];

  return (
    <div>
      <div className="mb-4 flex items-center justify-between">
        <h1 className="text-2xl font-bold text-gray-900">Departments</h1>
        <Button onClick={startCreate}>New department</Button>
      </div>

      <Table
        columns={columns}
        data={data?.data ?? []}
        rowKey={(row) => row.id}
        isLoading={isLoading}
      />

      <Modal
        isOpen={isModalOpen}
        title={editingId !== null ? 'Edit department' : 'Create department'}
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
              className="rounded-md border border-gray-300 px-3 py-2 text-sm"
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
            <input
              id="name"
              className="rounded-md border border-gray-300 px-3 py-2 text-sm"
              {...register('name')}
            />
          </FormField>

          <FormField label="Code" htmlFor="code" error={errors.code?.message}>
            <input
              id="code"
              className="rounded-md border border-gray-300 px-3 py-2 text-sm"
              {...register('code')}
            />
          </FormField>

          <FormField label="Description" htmlFor="description" error={errors.description?.message}>
            <textarea
              id="description"
              rows={3}
              className="rounded-md border border-gray-300 px-3 py-2 text-sm"
              {...register('description')}
            />
          </FormField>

          <div className="mt-2 flex justify-end gap-2">
            <Button type="button" variant="secondary" onClick={closeAndReset}>
              Cancel
            </Button>
            <Button type="submit" isLoading={mutation === 'create' || mutation === 'update'}>
              {editingId !== null ? 'Save changes' : 'Create department'}
            </Button>
          </div>
        </form>
      </Modal>
    </div>
  );
}

export default DepartmentPage;
