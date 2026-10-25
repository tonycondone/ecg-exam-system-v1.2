import { useState } from 'react';
import { useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { z } from 'zod';
import { Navigate, useNavigate } from 'react-router-dom';
import { useAuth } from '@/hooks/useAuth';
import { AuthCard } from '@/components/AuthCard';
import { PASSWORD_POLICY_HINT, strongPassword } from '@/utils/passwordPolicy';
import type { ApiError } from '@/types';

const changePasswordSchema = z
  .object({
    current_password: z.string().min(1, 'Temporary password is required'),
    password: strongPassword,
    password_confirmation: z.string().min(1, 'Type your new password again'),
  })
  .refine((values) => values.password === values.password_confirmation, {
    message: "The two passwords don't match",
    path: ['password_confirmation'],
  })
  .refine((values) => values.password !== values.current_password, {
    message: 'New password must be different from the temporary password',
    path: ['password'],
  });

type ChangePasswordFormValues = z.infer<typeof changePasswordSchema>;

/**
 * Shown when an IT admin has issued a temporary password (new account or
 * password reset). This is the only place a user can set their own password,
 * and only while `must_change_password` is true.
 */
export function ChangePasswordPage() {
  const { user, changePassword, logout } = useAuth();
  const navigate = useNavigate();
  const [apiError, setApiError] = useState<string | null>(null);

  const {
    register,
    handleSubmit,
    setError,
    formState: { errors, isSubmitting },
  } = useForm<ChangePasswordFormValues>({
    resolver: zodResolver(changePasswordSchema),
    defaultValues: { current_password: '', password: '', password_confirmation: '' },
  });

  if (user && !user.must_change_password) {
    return <Navigate to="/dashboard" replace />;
  }

  const onSubmit = async (values: ChangePasswordFormValues) => {
    setApiError(null);
    try {
      await changePassword(values);
      navigate('/dashboard', { replace: true });
    } catch (error) {
      const err = error as ApiError;
      const fieldErrors = err.errors ?? {};
      let handled = false;
      for (const field of ['current_password', 'password', 'password_confirmation'] as const) {
        const message = fieldErrors[field]?.[0];
        if (message) {
          setError(field, { message });
          handled = true;
        }
      }
      if (!handled) {
        setApiError(err.message || 'Unable to save your password.');
      }
    }
  };

  return (
    <AuthCard
      icon="key"
      title="Choose your password"
      lead={
        user
          ? `Hello ${user.name}. Your Superadmin (IT) gave you a temporary password. Replace it with one only you know.`
          : 'Replace your temporary password with one only you know.'
      }
      onSubmit={handleSubmit(onSubmit)}
    >
      <div className="field">
        <label htmlFor="current_password">
          Temporary password <i aria-hidden="true">*</i>
        </label>
        <input
          id="current_password"
          className="input"
          type="password"
          autoComplete="current-password"
          aria-invalid={errors.current_password ? true : undefined}
          {...register('current_password')}
        />
        {errors.current_password && (
          <p className="error-text" role="alert">
            {errors.current_password.message}
          </p>
        )}
      </div>

      <div className="field">
        <label htmlFor="password">
          New password <i aria-hidden="true">*</i>
        </label>
        <input
          id="password"
          className="input"
          type="password"
          autoComplete="new-password"
          aria-invalid={errors.password ? true : undefined}
          {...register('password')}
        />
        {errors.password ? (
          <p className="error-text" role="alert">
            {errors.password.message}
          </p>
        ) : (
          <p className="under" style={{ margin: '8px 0 0' }}>
            {PASSWORD_POLICY_HINT}
          </p>
        )}
      </div>

      <div className="field">
        <label htmlFor="password_confirmation">
          Type it again <i aria-hidden="true">*</i>
        </label>
        <input
          id="password_confirmation"
          className="input"
          type="password"
          autoComplete="new-password"
          aria-invalid={errors.password_confirmation ? true : undefined}
          {...register('password_confirmation')}
        />
        {errors.password_confirmation && (
          <p className="error-text" role="alert">
            {errors.password_confirmation.message}
          </p>
        )}
      </div>

      {apiError && (
        <p className="notice" role="alert">
          {apiError}
        </p>
      )}

      <button type="submit" className="btn block" disabled={isSubmitting}>
        {isSubmitting ? 'Saving...' : 'Save password'}
      </button>
      <button type="button" className="back" onClick={() => void logout()}>
        Log out instead
      </button>
    </AuthCard>
  );
}

export default ChangePasswordPage;
