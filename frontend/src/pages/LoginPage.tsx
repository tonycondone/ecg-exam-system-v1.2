import { useState } from 'react';
import { useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { z } from 'zod';
import { Link, useLocation, useNavigate } from 'react-router-dom';
import { useAuth } from '@/hooks/useAuth';
import { isTwoFactorChallenge } from '@/api/auth';
import { Icon } from '@/components/Icon';
import logo from '@/assets/ecg-logo.png';
import type { ApiError } from '@/types';

const loginSchema = z.object({
  email: z.string().min(1, 'Email is required').email('Enter a valid email address'),
  password: z.string().min(1, 'Password is required'),
});

type LoginFormValues = z.infer<typeof loginSchema>;

export function LoginPage() {
  const { login } = useAuth();
  const navigate = useNavigate();
  const location = useLocation();
  const [apiError, setApiError] = useState<string | null>(null);
  const [showPassword, setShowPassword] = useState(false);

  const {
    register,
    handleSubmit,
    formState: { errors, isSubmitting },
  } = useForm<LoginFormValues>({
    resolver: zodResolver(loginSchema),
    defaultValues: { email: '', password: '' },
  });

  const onSubmit = async (values: LoginFormValues) => {
    setApiError(null);
    try {
      const result = await login(values);
      const from = (location.state as { from?: { pathname: string } } | null)?.from;

      if (isTwoFactorChallenge(result)) {
        // Password OK, but not signed in until the authenticator code is
        // verified. The challenge lives only in router state (memory).
        navigate('/login/verify', {
          replace: true,
          state: {
            challengeToken: result.challenge_token,
            setupRequired: result.setup_required,
            passkeyAvailable: result.passkey_available,
            totpAvailable: result.totp_available,
            from,
          },
        });
        return;
      }

      const redirectTo = result?.user.must_change_password
        ? '/change-password'
        : (from?.pathname ?? '/dashboard');
      navigate(redirectTo, { replace: true });
    } catch (error) {
      const err = error as ApiError;
      setApiError(err.message || 'Unable to log in. Please check your credentials.');
    }
  };

  return (
    <main className="login">
      <section className="login-form">
        <div>
          <div className="brand">
            <img src={logo} alt="Electricity Company of Ghana" />
            <div>
              <b>Exam system</b>
              <span>ECG Training Centre</span>
            </div>
          </div>
          <h1>Welcome back!</h1>

          <form onSubmit={handleSubmit(onSubmit)} noValidate>
            {apiError && (
              <p className="notice" role="alert">
                {apiError}
              </p>
            )}

            <div className="field">
              <label htmlFor="email">
                Email <i aria-hidden="true">*</i>
              </label>
              <input
                id="email"
                className="input"
                type="email"
                autoComplete="username"
                placeholder="Enter your work email"
                aria-invalid={errors.email ? true : undefined}
                {...register('email')}
              />
              {errors.email && (
                <p className="error-text" role="alert">
                  {errors.email.message}
                </p>
              )}
            </div>

            <div className="field">
              <label htmlFor="password">
                Password <i aria-hidden="true">*</i>
              </label>
              <div className="control">
                <input
                  id="password"
                  className="input"
                  type={showPassword ? 'text' : 'password'}
                  autoComplete="current-password"
                  placeholder="Enter password"
                  aria-invalid={errors.password ? true : undefined}
                  {...register('password')}
                />
                <button
                  type="button"
                  className="toggle"
                  onClick={() => setShowPassword(!showPassword)}
                  aria-label={showPassword ? 'Hide password' : 'Show password'}
                >
                  <Icon name={showPassword ? 'eye' : 'eyeOff'} />
                </button>
              </div>
              {errors.password && (
                <p className="error-text" role="alert">
                  {errors.password.message}
                </p>
              )}
            </div>

            <div className="row">
              <span />
              <Link to="/forgot-password">Forgot your password?</Link>
            </div>

            <button type="submit" className="btn block" disabled={isSubmitting}>
              {isSubmitting ? 'Checking...' : 'Log in'}
            </button>
          </form>
        </div>
      </section>
      <div className="login-art" aria-hidden="true" />
    </main>
  );
}

export default LoginPage;
