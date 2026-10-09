import { useState } from 'react';
import { useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { z } from 'zod';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { createDirectorate, deleteDirectorate, listDirectorates } from '@/api/users';
import { Table } from '@/components/Table';
import type { TableColumn } from '@/components/Table';
import { Button } from '@/components/Button';
import { Modal } from '@/components/Modal';
import { FormField } from '@/components/FormField';
import { formatDate } from '@/utils/formatDate';
import type { Directorate } from '@/types';

const directorateSchema = z.object({
  name: z.string().min(1, 'Name is required'),
  code: z.string().min(1, 'Code is required'),
});

type DirectorateFormValues = z.infer<typeof directorateSchema>;

export function DirectoratesPage() {
  const queryClient = useQueryClient();
  const { data, isLoading } = useQuery({
    queryKey: ['directorates'],
    queryFn: listDirectorates,
  });

  const [isModalOpen, setIsModalOpen] = useState(false);

  const createMutation = useMutation({
    mutationFn: createDirectorate,
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: ['directorates'] });
      setIsModalOpen(false);
      reset();
    },
  });

  const deleteMutation = useMutation({
    mutationFn: deleteDirectorate,
    onSuccess: () => void queryClient.invalidateQueries({ queryKey: ['directorates'] }),
  });

  const {
    register,
    handleSubmit,
    reset,
    formState: { errors },
  } = useForm<DirectorateFormValues>({
    resolver: zodResolver(directorateSchema),
    defaultValues: { name: '', code: '' },
  });

  const columns: TableColumn<Directorate>[] = [
    { key: 'name', header: 'Name', render: (row) => row.name },
    { key: 'code', header: 'Code', render: (row) => row.code },
    { key: 'created_at', header: 'Created', render: (row) => formatDate(row.created_at) },
    {
      key: 'actions',
      header: 'Actions',
      render: (row) => (
        <Button
          variant="danger"
          isLoading={deleteMutation.isPending && deleteMutation.variables === row.id}
          onClick={() => deleteMutation.mutate(row.id)}
        >
          Delete
        </Button>
      ),
    },
  ];

  return (
    <div>
      <div className="mb-4 flex items-center justify-between">
        <h1 className="text-2xl font-bold text-gray-900">Directorates</h1>
        <Button onClick={() => setIsModalOpen(true)}>New directorate</Button>
      </div>

      <Table columns={columns} data={data ?? []} rowKey={(row) => row.id} isLoading={isLoading} />

      <Modal isOpen={isModalOpen} title="Create directorate" onClose={() => setIsModalOpen(false)}>
        <form
          onSubmit={handleSubmit((values) => createMutation.mutate(values))}
          className="flex flex-col gap-3"
          noValidate
        >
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
          <div className="mt-2 flex justify-end gap-2">
            <Button type="button" variant="secondary" onClick={() => setIsModalOpen(false)}>
              Cancel
            </Button>
            <Button type="submit" isLoading={createMutation.isPending}>
              Create directorate
            </Button>
          </div>
        </form>
      </Modal>
    </div>
  );
}

export default DirectoratesPage;
