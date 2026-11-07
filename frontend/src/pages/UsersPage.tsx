import { useEffect, useState } from 'react';
import type { FormEventHandler, ReactNode } from 'react';
import { useForm } from 'react-hook-form';
import type { FieldErrors, UseFormRegister } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { z } from 'zod';
import { useQuery } from '@tanstack/react-query';
import { useOutletContext, useSearchParams } from 'react-router-dom';
import {
  useUsersList,
  useCreateUser,
  useUpdateUser,
  useDeleteUser,
  useUnlockUser,
  useResetUserPassword,
  useResetUserTwoFactor,
} from '@/features/users/useUsers';
import { fetchOrganisation } from '@/api/admin';
import type { OrganisationDirectorate } from '@/api/admin';
import { useAuth } from '@/hooks/useAuth';
import { Icon } from '@/components/Icon';
import { Pager } from '@/components/Pager';
import { usePagination } from '@/hooks/usePagination';
import type { LayoutContext } from '@/components/AppLayout';
import { PASSWORD_POLICY_HINT, strongPassword } from '@/utils/passwordPolicy';
import { initials, roleLabel } from '@/utils/people';
import { formatDate } from '@/utils/dates';
import type { AccountStatus, ApiError, User, UserRole } from '@/types';

const ROLE_TABS: [UserRole | '', string][] = [
  ['', 'All'],
  ['superadmin', 'Superadmins (IT)'],
  ['moderator', 'Exam Moderators'],
  ['examiner', 'Examiners'],
  ['invigilator', 'Invigilators'],
];

/** Roles a Superadmin (IT) can give in this console (UserRole::assignableInConsole). */
const ROLE_CHOICES: [UserRole, string, string][] = [
  ['superadmin', 'Superadmin (IT)', 'Manages accounts. Cannot see any questions.'],
  [
    'examiner',
    'Examiner',
    'Writes questions for any job role in their directorate. Sees only their own.',
  ],
  [
    'moderator',
    'Exam Moderator',
    "Approves or rejects their directorate's questions, draws question sets and sets up quizzes.",
  ],
  [
    'invigilator',
    'Invigilator',
    'Runs quizzes in the exam lab for every directorate: extra time, new codes, results. Cannot see any questions.',
  ],
];

const STATUS_LABELS: Record<AccountStatus, string> = {
  active: 'Active',
  pending: 'Pending setup',
  locked: 'Locked',
  deactivated: 'Deactivated',
};

const STATUS_VALUES = Object.keys(STATUS_LABELS) as AccountStatus[];

/** Examiners and exam moderators work inside one directorate; Superadmins (IT) and invigilators have none. */
const needsDirectorate = (role: UserRole) => role === 'examiner' || role === 'moderator';

/**
 * Create and edit share one form shape; only create validates the
 * temporary password (edit never sends one).
 */
const userFormSchema = (password: z.ZodString) =>
  z
    .object({
      name: z.string().trim().min(1, 'Name is required'),
      email: z.string().min(1, 'Email is required').email('Enter a valid email address'),
      staff_id: z.string().trim().max(50, 'Staff ID must be at most 50 characters'),
      role: z.enum(['superadmin', 'examiner', 'moderator', 'invigilator']),
      directorate_id: z.string(),
      password,
    })
    .refine((values) => !needsDirectorate(values.role) || values.directorate_id !== '', {
      message: 'Choose the directorate they work in',
      path: ['directorate_id'],
    });

const createSchema = userFormSchema(strongPassword);
const editSchema = userFormSchema(z.string());

type UserFormValues = z.infer<typeof createSchema>;

const resetPasswordSchema = z.object({ password: strongPassword });
type ResetPasswordValues = z.infer<typeof resetPasswordSchema>;

/** Form string -> API value (IT admins have no directorate). */
const directorateFor = (role: UserRole, value: string) =>
  needsDirectorate(role) && value ? Number(value) : null;

export function UsersPage() {
  const { user: me } = useAuth();
  const { notify } = useOutletContext<LayoutContext>();
  const [params, setParams] = useSearchParams();
  const role = (params.get('role') ?? '') as UserRole | '';
  const status = STATUS_VALUES.includes(params.get('status') as AccountStatus)
    ? (params.get('status') as AccountStatus)
    : '';
  const search = params.get('search') ?? '';
  // Rows show a person with an avatar; a new filter or search starts at page 1.
  const { listRef, page, setPage, pageSize } = usePagination({
    rowHeight: 70,
    reserve: 110,
    resetOn: [role, status, search],
  });

  const setParam = (key: string, value: string) => {
    const next = new URLSearchParams(params);
    if (value) next.set(key, value);
    else next.delete(key);
    setParams(next);
  };

  const { data, isLoading, error } = useUsersList({
    page,
    per_page: pageSize,
    role: role || undefined,
    status: status || undefined,
    search: search || undefined,
  });
  const { data: directorates = [] } = useQuery({
    queryKey: ['admin', 'organisation'],
    queryFn: fetchOrganisation,
  });

  const updateUser = useUpdateUser();
  const deleteUser = useDeleteUser();
  const unlockUser = useUnlockUser();
  const resetTwoFactor = useResetUserTwoFactor();

  const [menuFor, setMenuFor] = useState<number | null>(null);
  const [creating, setCreating] = useState(false);
  const [editing, setEditing] = useState<User | null>(null);
  const [resetTarget, setResetTarget] = useState<User | null>(null);

  const run = async (action: () => Promise<unknown>, done: string) => {
    setMenuFor(null);
    try {
      await action();
      notify(done);
    } catch (err) {
      notify((err as ApiError).message || 'That did not work. Try again.');
    }
  };

  const users = data?.data ?? [];
  const meta = data?.meta;
  const counts = data?.counts ?? {};
  const allCount = Object.values(counts).reduce((sum, n) => sum + (n ?? 0), 0);

  return (
    <div onClick={() => menuFor !== null && setMenuFor(null)}>
      <div className="toolbar">
        <div className="tabs" role="tablist" aria-label="Filter by role">
          {ROLE_TABS.map(([value, label]) => (
            <button
              key={value || 'all'}
              type="button"
              role="tab"
              aria-selected={role === value}
              className={role === value ? 'active' : ''}
              onClick={() => setParam('role', value)}
            >
              {label}
              {data && <span>{value ? (counts[value] ?? 0) : allCount}</span>}
            </button>
          ))}
        </div>
        <input
          key={search}
          className="input"
          style={{ width: 240 }}
          aria-label="Search name, email or staff ID"
          placeholder="Search name, email or staff ID"
          defaultValue={search}
          onKeyDown={(event) => {
            if (event.key === 'Enter') setParam('search', event.currentTarget.value.trim());
          }}
        />
        <select
          className="select"
          aria-label="Status"
          value={status}
          onChange={(event) => setParam('status', event.target.value)}
        >
          <option value="">All statuses</option>
          {STATUS_VALUES.map((value) => (
            <option key={value} value={value}>
              {STATUS_LABELS[value]}
            </option>
          ))}
        </select>
        <button type="button" className="btn pill" onClick={() => setCreating(true)}>
          <Icon name="plus" size={16} /> Create user
        </button>
      </div>

      {error && <p className="notice">{(error as ApiError).message}</p>}

      {isLoading ? (
        <p className="muted">Loading users...</p>
      ) : users.length === 0 ? (
        <p className="empty">
          No users match. Clear the search or filters, or create a user with the button at the top.
        </p>
      ) : (
        <div ref={listRef}>
          <table className="table">
            <thead>
              <tr>
                <th>Name</th>
                <th>Role</th>
                <th>Directorate</th>
                <th>Status</th>
                <th>Authenticator</th>
                <th>Last login</th>
                <th>
                  <span className="sr-only">Actions</span>
                </th>
              </tr>
            </thead>
            <tbody>
              {users.map((row) => {
                const rowStatus = row.account_status ?? 'active';
                const isMe = row.id === me?.id;
                return (
                  <tr key={row.id}>
                    <td>
                      <div className="person">
                        <span className="avatar tint">{initials(row.name)}</span>
                        <span>
                          <b>
                            {row.name}
                            {isMe ? ' (you)' : ''}
                          </b>
                          <small>
                            {row.email}
                            {row.staff_id ? `, ${row.staff_id}` : ''}
                          </small>
                        </span>
                      </div>
                    </td>
                    <td>{roleLabel(row.role)}</td>
                    <td className={row.directorate ? '' : 'muted'}>
                      {row.directorate?.name ?? 'Not applicable'}
                    </td>
                    <td>
                      <span className={`status ${rowStatus === 'active' ? '' : rowStatus}`}>
                        {STATUS_LABELS[rowStatus]}
                      </span>
                    </td>
                    <td className={row.two_factor_enabled ? '' : 'muted'}>
                      {row.two_factor_enabled ? 'Linked' : 'Not set up'}
                    </td>
                    <td className={row.last_login_at ? '' : 'muted'}>
                      {formatDate(row.last_login_at)}
                    </td>
                    <td>
                      <div className="menu-wrap">
                        <button
                          type="button"
                          className="menu-btn"
                          aria-label={`Actions for ${row.name}`}
                          aria-expanded={menuFor === row.id}
                          onClick={(event) => {
                            event.stopPropagation();
                            setMenuFor(menuFor === row.id ? null : row.id);
                          }}
                        >
                          <Icon name="dots" />
                        </button>
                        {menuFor === row.id && (
                          <div className="menu" onClick={(event) => event.stopPropagation()}>
                            <button
                              type="button"
                              onClick={() => {
                                setMenuFor(null);
                                setEditing(row);
                              }}
                            >
                              Edit details
                            </button>
                            {rowStatus === 'locked' && (
                              <button
                                type="button"
                                onClick={() =>
                                  void run(
                                    () => unlockUser.mutateAsync(row.id),
                                    `${row.name} was unlocked.`,
                                  )
                                }
                              >
                                Unlock account
                              </button>
                            )}
                            {rowStatus !== 'deactivated' && (
                              <button
                                type="button"
                                onClick={() => {
                                  setMenuFor(null);
                                  setResetTarget(row);
                                }}
                              >
                                Reset password
                              </button>
                            )}
                            {row.two_factor_enabled && (
                              <button
                                type="button"
                                onClick={() => {
                                  if (
                                    window.confirm(
                                      `Reset the authenticator for ${row.name}? They will be signed out and must link Microsoft Authenticator again at next sign-in.`,
                                    )
                                  ) {
                                    void run(
                                      () => resetTwoFactor.mutateAsync(row.id),
                                      `${row.name}'s authenticator was reset.`,
                                    );
                                  }
                                }}
                              >
                                Reset authenticator
                              </button>
                            )}
                            {rowStatus === 'deactivated' ? (
                              <button
                                type="button"
                                onClick={() =>
                                  void run(
                                    () =>
                                      updateUser.mutateAsync({
                                        id: row.id,
                                        payload: { status: 'active' },
                                      }),
                                    `${row.name} was reactivated.`,
                                  )
                                }
                              >
                                Reactivate account
                              </button>
                            ) : (
                              !isMe && (
                                <button
                                  type="button"
                                  className="bad"
                                  onClick={() => {
                                    if (
                                      window.confirm(
                                        `Deactivate ${row.name}? They are signed out straight away and can't sign in until reactivated.`,
                                      )
                                    ) {
                                      void run(
                                        () =>
                                          updateUser.mutateAsync({
                                            id: row.id,
                                            payload: { status: 'inactive' },
                                          }),
                                        `${row.name} was deactivated.`,
                                      );
                                    }
                                  }}
                                >
                                  Deactivate account
                                </button>
                              )
                            )}
                            {!isMe && (
                              <button
                                type="button"
                                className="bad"
                                onClick={() => {
                                  if (
                                    window.confirm(
                                      `Delete ${row.name}'s account? This can't be undone here.`,
                                    )
                                  ) {
                                    void run(
                                      () => deleteUser.mutateAsync(row.id),
                                      `${row.name}'s account was deleted.`,
                                    );
                                  }
                                }}
                              >
                                Delete account
                              </button>
                            )}
                          </div>
                        )}
                      </div>
                    </td>
                  </tr>
                );
              })}
            </tbody>
          </table>
          <Pager
            page={page}
            pageSize={pageSize}
            total={meta?.total ?? 0}
            onPage={setPage}
            noun="users"
          />
        </div>
      )}

      {creating && (
        <CreateUserModal
          directorates={directorates}
          onClose={() => setCreating(false)}
          onCreated={(name) => {
            setCreating(false);
            notify(
              `${name} was created. Give them their temporary password; they'll choose their own and link Microsoft Authenticator at first sign-in.`,
            );
          }}
        />
      )}

      {editing && (
        <EditUserModal
          user={editing}
          directorates={directorates}
          onClose={() => setEditing(null)}
          onSaved={(name) => {
            setEditing(null);
            notify(`${name}'s details were saved.`);
          }}
        />
      )}

      {resetTarget && (
        <ResetPasswordModal
          user={resetTarget}
          onClose={() => setResetTarget(null)}
          onDone={(name) => {
            setResetTarget(null);
            notify(`A temporary password was set for ${name}. They've been signed out everywhere.`);
          }}
        />
      )}
    </div>
  );
}

function Modal({
  label,
  onClose,
  onSubmit,
  children,
}: {
  label: string;
  onClose: () => void;
  onSubmit: FormEventHandler<HTMLFormElement>;
  children: ReactNode;
}) {
  useEffect(() => {
    const onKey = (event: KeyboardEvent) => event.key === 'Escape' && onClose();
    window.addEventListener('keydown', onKey);
    return () => window.removeEventListener('keydown', onKey);
  }, [onClose]);

  return (
    <div
      className="modal-back"
      onMouseDown={(event) => event.target === event.currentTarget && onClose()}
    >
      <form
        className="modal"
        onSubmit={onSubmit}
        role="dialog"
        aria-modal="true"
        aria-label={label}
        noValidate
      >
        {children}
      </form>
    </div>
  );
}

/** Name, email, staff ID, role and directorate - shared by create and edit. */
function DetailsFields({
  register,
  errors,
  role,
  directorates,
  roleLocked = false,
}: {
  register: UseFormRegister<UserFormValues>;
  errors: FieldErrors<UserFormValues>;
  role: UserRole;
  directorates: OrganisationDirectorate[];
  /** Editing yourself: your own role can't change. */
  roleLocked?: boolean;
}) {
  return (
    <>
      <div className="field">
        <label htmlFor="u-name">
          Full name <i aria-hidden="true">*</i>
        </label>
        <input id="u-name" className="input" autoFocus {...register('name')} />
        {errors.name && <p className="error-text">{errors.name.message}</p>}
      </div>
      <div className="field">
        <label htmlFor="u-email">
          Work email <i aria-hidden="true">*</i>
        </label>
        <input id="u-email" className="input" type="email" {...register('email')} />
        {errors.email && <p className="error-text">{errors.email.message}</p>}
      </div>
      <div className="field">
        <label htmlFor="u-staff">Staff ID</label>
        <input id="u-staff" className="input" placeholder="Optional" {...register('staff_id')} />
        {errors.staff_id && <p className="error-text">{errors.staff_id.message}</p>}
      </div>
      <div className="field">
        <span className="label">
          Role{' '}
          <i aria-hidden="true" style={{ color: 'var(--red)', fontStyle: 'normal' }}>
            *
          </i>
        </span>
        {roleLocked ? (
          // Nobody changes their own role (the server refuses it too).
          <p className="under" style={{ margin: '4px 0 0' }}>
            <b>{roleLabel(role)}</b>. You can&apos;t change your own role; ask another
            Superadmin (IT).
          </p>
        ) : (
          <>
            <div className="picks">
              {ROLE_CHOICES.map(([value, label]) => (
                <label key={value}>
                  <input type="radio" value={value} {...register('role')} /> {label}
                </label>
              ))}
            </div>
            <p className="under" style={{ margin: '8px 0 0' }}>
              {ROLE_CHOICES.find(([value]) => value === role)?.[2]}
            </p>
          </>
        )}
      </div>
      {needsDirectorate(role) && (
        <div className="field">
          <label htmlFor="u-directorate">
            Directorate <i aria-hidden="true">*</i>
          </label>
          {directorates.length === 0 ? (
            <p className="empty">
              There are no directorates yet. Add one on the Directorates page first.
            </p>
          ) : (
            <select
              id="u-directorate"
              className="select"
              style={{ width: '100%' }}
              {...register('directorate_id')}
            >
              <option value="">Choose a directorate</option>
              {directorates.map((directorate) => (
                <option key={directorate.id} value={String(directorate.id)}>
                  {directorate.name}
                </option>
              ))}
            </select>
          )}
          {errors.directorate_id && <p className="error-text">{errors.directorate_id.message}</p>}
        </div>
      )}
    </>
  );
}

function CreateUserModal({
  directorates,
  onClose,
  onCreated,
}: {
  directorates: OrganisationDirectorate[];
  onClose: () => void;
  onCreated: (name: string) => void;
}) {
  const createUser = useCreateUser();
  const {
    register,
    handleSubmit,
    watch,
    formState: { errors },
  } = useForm<UserFormValues>({
    resolver: zodResolver(createSchema),
    defaultValues: {
      name: '',
      email: '',
      staff_id: '',
      role: 'examiner',
      directorate_id: '',
      password: '',
    },
  });
  const role = watch('role');

  const onSubmit = (values: UserFormValues) => {
    createUser.mutate(
      {
        name: values.name,
        email: values.email,
        role: values.role,
        password: values.password,
        // Optional: null rather than "" so the unique rule ignores it.
        staff_id: values.staff_id || null,
        directorate_id: directorateFor(values.role, values.directorate_id),
      },
      { onSuccess: () => onCreated(values.name) },
    );
  };

  return (
    <Modal label="Create user" onClose={onClose} onSubmit={handleSubmit(onSubmit)}>
      <h2>Create user</h2>
      <p className="lead">
        Set a temporary password to give them. They&apos;ll replace it and link Microsoft
        Authenticator the first time they sign in.
      </p>
      <DetailsFields register={register} errors={errors} role={role} directorates={directorates} />
      <div className="field">
        <label htmlFor="u-password">
          Temporary password <i aria-hidden="true">*</i>
        </label>
        <input
          id="u-password"
          className="input"
          type="password"
          autoComplete="new-password"
          {...register('password')}
        />
        {errors.password ? (
          <p className="error-text">{errors.password.message}</p>
        ) : (
          <p className="under" style={{ margin: '8px 0 0' }}>
            {PASSWORD_POLICY_HINT}
          </p>
        )}
      </div>
      {createUser.error && (
        <p className="notice" role="alert">
          {(createUser.error as ApiError).message}
        </p>
      )}
      <div className="modal-actions">
        <button type="button" className="btn ghost" onClick={onClose}>
          Cancel
        </button>
        <button type="submit" className="btn" disabled={createUser.isPending}>
          {createUser.isPending ? 'Creating...' : 'Create user'}
        </button>
      </div>
    </Modal>
  );
}

function EditUserModal({
  user,
  directorates,
  onClose,
  onSaved,
}: {
  user: User;
  directorates: OrganisationDirectorate[];
  onClose: () => void;
  onSaved: (name: string) => void;
}) {
  const { user: me } = useAuth();
  const updateUser = useUpdateUser();
  const {
    register,
    handleSubmit,
    watch,
    formState: { errors },
  } = useForm<UserFormValues>({
    resolver: zodResolver(editSchema),
    defaultValues: {
      name: user.name,
      email: user.email,
      staff_id: user.staff_id ?? '',
      role: user.role,
      directorate_id: user.directorate_id ? String(user.directorate_id) : '',
      password: '',
    },
  });
  const role = watch('role');

  const onSubmit = (values: UserFormValues) => {
    updateUser.mutate(
      {
        id: user.id,
        payload: {
          name: values.name,
          email: values.email,
          role: values.role,
          staff_id: values.staff_id || null,
          directorate_id: directorateFor(values.role, values.directorate_id),
        },
      },
      { onSuccess: () => onSaved(values.name) },
    );
  };

  return (
    <Modal label="Edit user" onClose={onClose} onSubmit={handleSubmit(onSubmit)}>
      <h2>Edit user</h2>
      <p className="lead">Changes take effect straight away.</p>
      <DetailsFields
        register={register}
        errors={errors}
        role={role}
        directorates={directorates}
        roleLocked={me?.id === user.id}
      />
      {updateUser.error && (
        <p className="notice" role="alert">
          {(updateUser.error as ApiError).message}
        </p>
      )}
      <div className="modal-actions">
        <button type="button" className="btn ghost" onClick={onClose}>
          Cancel
        </button>
        <button type="submit" className="btn" disabled={updateUser.isPending}>
          {updateUser.isPending ? 'Saving...' : 'Save changes'}
        </button>
      </div>
    </Modal>
  );
}

function ResetPasswordModal({
  user,
  onClose,
  onDone,
}: {
  user: User;
  onClose: () => void;
  onDone: (name: string) => void;
}) {
  const resetPassword = useResetUserPassword();
  const {
    register,
    handleSubmit,
    formState: { errors },
  } = useForm<ResetPasswordValues>({
    resolver: zodResolver(resetPasswordSchema),
    defaultValues: { password: '' },
  });

  const onSubmit = (values: ResetPasswordValues) => {
    resetPassword.mutate(
      { id: user.id, password: values.password },
      { onSuccess: () => onDone(user.name) },
    );
  };

  return (
    <Modal label="Reset password" onClose={onClose} onSubmit={handleSubmit(onSubmit)}>
      <h2>Reset password</h2>
      <p className="lead">
        Set a temporary password for {user.name} and give it to them directly. They&apos;ll choose
        their own when they next sign in. This also unlocks the account and signs them out
        everywhere.
      </p>
      <div className="field">
        <label htmlFor="reset_password">
          Temporary password <i aria-hidden="true">*</i>
        </label>
        <input
          id="reset_password"
          className="input"
          type="password"
          autoComplete="new-password"
          autoFocus
          {...register('password')}
        />
        {errors.password ? (
          <p className="error-text">{errors.password.message}</p>
        ) : (
          <p className="under" style={{ margin: '8px 0 0' }}>
            {PASSWORD_POLICY_HINT}
          </p>
        )}
      </div>
      {resetPassword.error && (
        <p className="notice" role="alert">
          {(resetPassword.error as ApiError).message}
        </p>
      )}
      <div className="modal-actions">
        <button type="button" className="btn ghost" onClick={onClose}>
          Cancel
        </button>
        <button type="submit" className="btn" disabled={resetPassword.isPending}>
          {resetPassword.isPending ? 'Saving...' : 'Reset password'}
        </button>
      </div>
    </Modal>
  );
}

export default UsersPage;
