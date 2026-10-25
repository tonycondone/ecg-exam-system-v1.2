import type { FormEventHandler, ReactNode } from 'react';
import { Link } from 'react-router-dom';
import { Icon } from '@/components/Icon';
import type { IconName } from '@/components/Icon';

type BadgeTone = 'default' | 'ok' | 'bad';

interface AuthCardProps {
  icon: IconName;
  tone?: BadgeTone;
  title: string;
  lead?: ReactNode;
  children?: ReactNode;
  /** Render the card as a <form> with this submit handler. */
  onSubmit?: FormEventHandler<HTMLFormElement>;
}

/**
 * Centred card used by every sign-in step after the login page: a round
 * icon badge (blue, green for success, red for a problem), a heading, and a
 * one-line explanation above the step's own content.
 */
export function AuthCard({ icon, tone = 'default', title, lead, children, onSubmit }: AuthCardProps) {
  const body = (
    <>
      <div className={`badge-icon${tone === 'default' ? '' : ` ${tone}`}`}>
        <Icon name={icon} size={tone === 'default' ? 24 : 26} />
      </div>
      <h1>{title}</h1>
      {lead && <p className="lead">{lead}</p>}
      {children}
    </>
  );

  return (
    <main className="auth">
      {onSubmit ? (
        <form className="auth-card" onSubmit={onSubmit} noValidate>
          {body}
        </form>
      ) : (
        <div className="auth-card">{body}</div>
      )}
    </main>
  );
}

export function BackToLogin() {
  return (
    <Link to="/login" replace className="back">
      <Icon name="back" size={16} /> Back to log in
    </Link>
  );
}

export function HelpRow({ children = 'Contact your Superadmin (IT)' }: { children?: ReactNode }) {
  return (
    <div className="links">
      <span>Lost your phone?</span>
      <b style={{ color: 'var(--link)', fontWeight: 500 }}>{children}</b>
    </div>
  );
}
