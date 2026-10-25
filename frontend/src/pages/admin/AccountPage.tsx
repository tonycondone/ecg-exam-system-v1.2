import { useAuth } from '@/hooks/useAuth';
import { roleLabel } from '@/utils/people';

/**
 * The signed-in IT admin's own account. Passwords are only ever set from a
 * temporary password an IT admin issues, so there is no change-password form
 * here: another IT admin resets it.
 */
export function AccountPage() {
  const { user } = useAuth();
  if (!user) return null;

  return (
    <div className="narrow">
      <section className="card" style={{ marginBottom: 24 }}>
        <div className="section-head">
          <h2>Personal information</h2>
        </div>
        <p>
          <b>{user.name}</b>
        </p>
        <p className="muted">{user.email}</p>
        <p className="muted" style={{ marginTop: 12 }}>
          {roleLabel(user.role)}
          {user.staff_id ? `, staff ID ${user.staff_id}` : ''}
        </p>
        <p className="under" style={{ marginBottom: 0 }}>
          To change your name or email, ask another Superadmin (IT).
        </p>
      </section>

      <section className="card">
        <div className="section-head">
          <h2>Sign-in security</h2>
        </div>
        <p>
          <span className={`status ${user.two_factor_enabled ? '' : 'pending'}`}>
            {user.two_factor_enabled ? 'Microsoft Authenticator linked' : 'Authenticator not linked'}
          </span>
        </p>
        <p className="under" style={{ marginBottom: 0 }}>
          Forgotten your password or replaced your phone? Ask another Superadmin (IT) to reset your password or
          your authenticator from the Users page. You&apos;ll set a new one at your next sign-in.
        </p>
      </section>
    </div>
  );
}

export default AccountPage;
