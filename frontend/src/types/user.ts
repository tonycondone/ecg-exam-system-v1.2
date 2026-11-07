/**
 * User, role, and organisational structure types.
 */

export type UserRole = 'superadmin' | 'examiner' | 'moderator' | 'invigilator';

export type UserStatus = 'active' | 'inactive';

export type AccountStatus = 'active' | 'pending' | 'locked' | 'deactivated';

export interface Directorate {
  id: number;
  name: string;
  code: string | null;
  description: string | null;
  status: UserStatus;
  created_at: string;
  updated_at: string;
}

/** A job role (designation) within a directorate; questions are written for one. */
export interface JobRole {
  id: number;
  name: string;
  directorate_id: number;
  created_at: string;
  updated_at: string;
}

export interface User {
  id: number;
  name: string;
  email: string;
  staff_id: string | null;
  role: UserRole;
  status: UserStatus;
  /** Set when the account was locked after too many failed logins. */
  locked_at: string | null;
  failed_login_attempts: number;
  /** True while the user is on a temporary password issued by an IT admin. */
  must_change_password: boolean;
  /** True once the user has linked an authenticator app (Microsoft Authenticator etc.). */
  two_factor_enabled: boolean;
  /** Console status, most urgent first (see User::accountStatus on the backend). */
  account_status?: AccountStatus;
  /** Latest successful sign-in; only on the user list. */
  last_login_at?: string | null;
  /** Admins and superadmins work in one directorate; IT admins have none. */
  directorate_id: number | null;
  directorate?: Pick<Directorate, 'id' | 'name'> | null;
  created_at: string;
  updated_at: string;
}
