import { useAuth } from '@/hooks/useAuth';
import type { UserRole } from '@/types';

export interface PermissionHelpers {
  role: UserRole | null;
  hasRole: (...roles: UserRole[]) => boolean;
  isModerator: () => boolean;
  isExaminer: () => boolean;
  isSuperadmin: () => boolean;
  isInvigilator: () => boolean;
  /** Only superadmins approve/reject questions. */
  canApprove: () => boolean;
  /** Only it-admin may manage users and directorates. */
  canManageUsers: () => boolean;
  /** Admins and superadmins write questions; IT admins never see them. */
  canManageQuestions: () => boolean;
  /** Only superadmins draw random sets from the bank. */
  canDrawSets: () => boolean;
  /** Quiz list, live view and results: moderators (own directorate) and invigilators (all). */
  canViewQuizzes: () => boolean;
  /** Create and edit quizzes, import candidates, send codes: exam moderators. */
  canSetUpQuizzes: () => boolean;
  /** Run quizzes in the lab (extra time, new codes, reopen, close later): invigilators. */
  canInvigilate: () => boolean;
  /** Resend one code email: both, as the moderator may not be around on the day. */
  canResendCodes: () => boolean;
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
    isModerator: () => hasRole('moderator'),
    isExaminer: () => hasRole('examiner'),
    isSuperadmin: () => hasRole('superadmin'),
    isInvigilator: () => hasRole('invigilator'),
    canApprove: () => hasRole('moderator'),
    canManageUsers: () => hasRole('superadmin'),
    canManageQuestions: () => hasRole('examiner', 'moderator'),
    canDrawSets: () => hasRole('moderator'),
    canViewQuizzes: () => hasRole('moderator', 'invigilator'),
    canSetUpQuizzes: () => hasRole('moderator'),
    canInvigilate: () => hasRole('invigilator'),
    canResendCodes: () => hasRole('moderator', 'invigilator'),
  };
}
