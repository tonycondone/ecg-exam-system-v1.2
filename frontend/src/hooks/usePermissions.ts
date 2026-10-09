import { useAuth } from '@/hooks/useAuth';
import type { UserRole } from '@/types';

export interface PermissionHelpers {
  role: UserRole | null;
  hasRole: (...roles: UserRole[]) => boolean;
  isSuperadmin: () => boolean;
  isAdmin: () => boolean;
  isItAdmin: () => boolean;
  isCandidate: () => boolean;
  /** Only superadmins may approve/reject questions. */
  canApprove: () => boolean;
  /** Only it-admin may manage users and directorates. */
  canManageUsers: () => boolean;
  /** Admins, superadmins, and it-admins may author/manage questions and exams. */
  canManageQuestions: () => boolean;
  canManageExams: () => boolean;
}

/**
 * Centralised role-check helpers so pages/components don't scatter raw
 * string comparisons against `user.role`.
 *
 * NOTE: Must match backend policies exactly (see backend/app/Policies/).
 */
export function usePermissions(): PermissionHelpers {
  const { user } = useAuth();
  const role = user?.role ?? null;

  const hasRole = (...roles: UserRole[]): boolean => (role ? roles.includes(role) : false);

  return {
    role,
    hasRole,
    isSuperadmin: () => hasRole('superadmin'),
    isAdmin: () => hasRole('admin'),
    isItAdmin: () => hasRole('it-admin'),
    isCandidate: () => hasRole('candidate'),
    canApprove: () => hasRole('superadmin'),
    canManageUsers: () => hasRole('it-admin'),
    canManageQuestions: () => hasRole('admin', 'superadmin', 'it-admin'),
    canManageExams: () => hasRole('admin', 'superadmin', 'it-admin'),
  };
}
