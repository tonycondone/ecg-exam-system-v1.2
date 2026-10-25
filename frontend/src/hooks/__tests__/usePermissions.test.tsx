import { describe, expect, it } from 'vitest';
import { renderHook } from '@testing-library/react';
import type { ReactNode } from 'react';
import { usePermissions } from '@/hooks/usePermissions';
import { AuthContext } from '@/context/AuthContext';
import type { AuthContextValue } from '@/context/AuthContext';
import type { User, UserRole } from '@/types';

function buildUser(role: UserRole): User {
  return {
    id: 1,
    name: 'Test User',
    email: 'test@ecg.test',
    staff_id: null,
    role,
    status: 'active',
    locked_at: null,
    failed_login_attempts: 0,
    must_change_password: false,
    two_factor_enabled: true,
    directorate_id: role === 'superadmin' ? null : 1,
    created_at: '2026-01-01T00:00:00Z',
    updated_at: '2026-01-01T00:00:00Z',
  };
}

function wrapperFor(role: UserRole | null) {
  const authValue: AuthContextValue = {
    user: role ? buildUser(role) : null,
    isAuthenticated: role !== null,
    isLoading: false,
    login: async () => ({ user: buildUser('examiner') }),
    verifyTwoFactor: async () => buildUser('examiner'),
    logout: async () => undefined,
    changePassword: async () => buildUser('examiner'),
    signIn: () => undefined,
  };

  return function Wrapper({ children }: { children: ReactNode }) {
    return <AuthContext.Provider value={authValue}>{children}</AuthContext.Provider>;
  };
}

const permissionsFor = (role: UserRole | null) =>
  renderHook(() => usePermissions(), { wrapper: wrapperFor(role) }).result.current;

describe('usePermissions', () => {
  it('lets admins and superadmins write questions, never IT admins', () => {
    expect(permissionsFor('examiner').canManageQuestions()).toBe(true);
    expect(permissionsFor('moderator').canManageQuestions()).toBe(true);
    expect(permissionsFor('superadmin').canManageQuestions()).toBe(false);
  });

  it('gives approvals and question sets to superadmins only', () => {
    const superadmin = permissionsFor('moderator');
    expect(superadmin.canApprove()).toBe(true);
    expect(superadmin.canDrawSets()).toBe(true);

    for (const role of ['examiner', 'superadmin'] as UserRole[]) {
      expect(permissionsFor(role).canApprove()).toBe(false);
      expect(permissionsFor(role).canDrawSets()).toBe(false);
    }
  });

  it('restricts user management to it-admin only', () => {
    expect(permissionsFor('superadmin').canManageUsers()).toBe(true);
    expect(permissionsFor('examiner').canManageUsers()).toBe(false);
    expect(permissionsFor('moderator').canManageUsers()).toBe(false);
  });

  it('correctly identifies superadmin via isModerator()', () => {
    const superadmin = permissionsFor('moderator');
    expect(superadmin.isModerator()).toBe(true);
    expect(superadmin.isExaminer()).toBe(false);
  });

  it('returns false for all role checks when unauthenticated', () => {
    const guest = permissionsFor(null);
    expect(guest.role).toBeNull();
    expect(guest.canApprove()).toBe(false);
    expect(guest.canManageUsers()).toBe(false);
    expect(guest.canManageQuestions()).toBe(false);
  });
});
