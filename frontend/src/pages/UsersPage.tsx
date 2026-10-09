import { useState } from 'react';
import { useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { z } from 'zod';
import { useUsersList, useCreateUser, useDeleteUser } from '@/features/users/useUsers';
import { PageHeader } from '@/components/PageHeader';
import { Table } from '@/components/Table';
import type { TableColumn } from '@/components/Table';
import { Button } from '@/components/Button';
import { Modal } from '@/components/Modal';
import { FormField } from '@/components/FormField';
import { Badge } from '@/components/Badge';
import { inputClassName } from '@/utils/ui';
import { ActiveInactiveBadge } from '@/features/questions/statusBadge';
import type { User, UserRole } from '@/types';

const ROLES: UserRole[] = ['it-admin', 'admin', 'superadmin', 'candidate'];

const userSchema = z.object({
  name: z.string().min(1, 'Name is required'),
  email: z.string().min(1, 'Email is required').email('Enter a valid email address'),
  role: z.enum(['it-admin', 'admin', 'superadmin', 'candidate']),
  password: z.string().min(8, 'Password must be at least 8 characters'),
});

type UserFormValues = z.infer<typeof userSchema>;

export function UsersPage() {
  const [page] = useState(1);
  const { data, isLoading } = useUsersList({ page });
  const createUserMutation = useCreateUser();
  const deleteUserMutation = useDeleteUser();
  const [isModalOpen, setIsModalOpen] = useState(false);

  const {
    register,
    handleSubmit,
    reset,
    formState: { errors },
  } = useForm<UserFormValues>({
    resolver: zodResolver(userSchema),
    defaultValues: { name: '', email: '', role: 'candidate', password: '' },
  });

  const onCreate = (values: UserFormValues) => {
    createUserMutation.mutate(values, {
      onSuccess: () => {
        setIsModalOpen(false);
        reset();
      },
    });
  };

  const columns: TableColumn<User>[] = [
    { key: 'name', header: 'Name', render: (row) => row.name },
    { key: 'email', header: 'Email', render: (row) => row.email },
    { key: 'role', header: 'Role', render: (row) => <Badge tone="blue">{row.role}</Badge> },
    {
      key: 'status',
      header: 'Status',
      render: (row) => <ActiveInactiveBadge status={row.status} />,
    },
    {
      key: 'actions',
      header: 'Actions',
      render: (row) => (
        <Button
          variant="danger"
          isLoading={deleteUserMutation.isPending && deleteUserMutation.variables === row.id}
          onClick={() => deleteUserMutation.mutate(row.id)}
        >
          Delete
        </Button>
      ),
    },
  ];

  return (
    <div>
      <PageHeader
        title="Users"
        actions={<Button onClick={() => setIsModalOpen(true)}>New user</Button>}
      />

      <Table columns={columns} data={data?.data ?? []} rowKey={(row) => row.id} isLoading={isLoading} />

      <Modal isOpen={isModalOpen} title="Create user" onClose={() => setIsModalOpen(false)}>
        <form onSubmit={handleSubmit(onCreate)} className="flex flex-col gap-3" noValidate>
          <FormField label="Name" htmlFor="name" error={errors.name?.message}>
            <input id="name" className={inputClassName} {...register('name')} />
          </FormField>
          <FormField label="Email" htmlFor="email" error={errors.email?.message}>
            <input
              id="email"
              type="email"
              className={inputClassName}
              {...register('email')}
            />
          </FormField>
          <FormField label="Role" htmlFor="role" error={errors.role?.message}>
            <select id="role" className={inputClassName} {...register('role')}>
              {ROLES.map((role) => (
                <option key={role} value={role}>
                  {role}
                </option>
              ))}
            </select>
          </FormField>
          <FormField label="Temporary password" htmlFor="password" error={errors.password?.message}>
            <input
              id="password"
              type="password"
              className={inputClassName}
              {...register('password')}
            />
          </FormField>
          <div className="mt-2 flex justify-end gap-2">
            <Button type="button" variant="secondary" onClick={() => setIsModalOpen(false)}>
              Cancel
            </Button>
            <Button type="submit" isLoading={createUserMutation.isPending}>
              Create user
            </Button>
          </div>
        </form>
      </Modal>
    </div>
  );
}

export default UsersPage;
