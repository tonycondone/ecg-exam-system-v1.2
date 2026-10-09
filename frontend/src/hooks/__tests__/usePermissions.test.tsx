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
    role,
    status: 'active',
    directorate_id: 1,
    job_role_id: 1,
    training_program_id: 1,
    created_at: '2026-01-01T00:00:00Z',
    updated_at: '2026-01-01T00:00:00Z',
  };
}

function wrapperFor(role: UserRole | null) {
  const authValue: AuthContextValue = {
    user: role ? buildUser(role) : null,
    isAuthenticated: role !== null,
    isLoading: false,
    login: async () => buildUser('candidate'),
    logout: async () => undefined,
  };

  return function Wrapper({ children }: { children: ReactNode }) {
    return <AuthContext.Provider value={authValue}>{children}</AuthContext.Provider>;
  };
}

describe('usePermissions', () => {
  it('grants approval rights to superadmin only, question mgmt to admin/superadmin/it-admin', () => {
    for (const role of ['admin', 'superadmin', 'it-admin'] as UserRole[]) {
      const { result } = renderHook(() => usePermissions(), { wrapper: wrapperFor(role) });
      expect(result.current.canManageQuestions()).toBe(true);
    }

    const { result: superadminResult } = renderHook(() => usePermissions(), {
      wrapper: wrapperFor('superadmin'),
    });
    expect(superadminResult.current.canApprove()).toBe(true);

    for (const role of ['admin', 'it-admin'] as UserRole[]) {
      const { result } = renderHook(() => usePermissions(), { wrapper: wrapperFor(role) });
      expect(result.current.canApprove()).toBe(false);
    }
  });

  it('denies approval and question management rights to candidates', () => {
    const { result } = renderHook(() => usePermissions(), { wrapper: wrapperFor('candidate') });
    expect(result.current.canApprove()).toBe(false);
    expect(result.current.canManageQuestions()).toBe(false);
    expect(result.current.isCandidate()).toBe(true);
  });

  it('restricts user management to it-admin only', () => {
    const itAdmin = renderHook(() => usePermissions(), { wrapper: wrapperFor('it-admin') });
    expect(itAdmin.result.current.canManageUsers()).toBe(true);

    for (const role of ['admin', 'superadmin', 'candidate'] as UserRole[]) {
      const { result } = renderHook(() => usePermissions(), { wrapper: wrapperFor(role) });
      expect(result.current.canManageUsers()).toBe(false);
    }
  });

  it('correctly identifies superadmin via isSuperadmin()', () => {
    const { result } = renderHook(() => usePermissions(), { wrapper: wrapperFor('superadmin') });
    expect(result.current.isSuperadmin()).toBe(true);
    expect(result.current.isAdmin()).toBe(false);
  });

  it('returns false for all role checks when unauthenticated', () => {
    const { result } = renderHook(() => usePermissions(), { wrapper: wrapperFor(null) });
    expect(result.current.role).toBeNull();
    expect(result.current.canApprove()).toBe(false);
    expect(result.current.canManageUsers()).toBe(false);
    expect(result.current.isCandidate()).toBe(false);
  });
});
