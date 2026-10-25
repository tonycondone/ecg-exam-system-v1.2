import { AuthCard, BackToLogin } from '@/components/AuthCard';

/**
 * Password recovery is admin-driven (no email is configured): an IT admin
 * issues a temporary password, which the user replaces at next sign-in.
 */
export function ForgotPasswordPage() {
  return (
    <AuthCard
      icon="key"
      title="Forgot your password?"
      lead="Passwords are reset by a Superadmin (IT). Ask them to set a temporary password for you."
    >
      <p className="notice info">
        When you next sign in with the temporary password, you&apos;ll be asked to choose a new
        one that only you know.
      </p>
      <BackToLogin />
    </AuthCard>
  );
}

export default ForgotPasswordPage;
