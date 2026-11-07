import { render, screen, within } from '@testing-library/react';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { MemoryRouter, Outlet, Route, Routes } from 'react-router-dom';
import { describe, it, expect, beforeEach, vi } from 'vitest';
import { AuthContext } from '@/context/AuthContext';
import type { AuthContextValue } from '@/context/AuthContext';
import type { User, UserRole } from '@/types';
import type { LayoutContext } from '@/components/AppLayout';
import { UsersPage } from '../UsersPage';

function buildUser(role: UserRole): User {
  return {
    id: 1,
    name: 'Test Person',
    email: 'test@ecg.test',
    staff_id: null,
    role,
    status: 'active',
    locked_at: null,
    failed_login_attempts: 0,
    must_change_password: false,
    two_factor_enabled: true,
    directorate_id: null,
    created_at: '2026-01-01T00:00:00Z',
    updated_at: '2026-01-01T00:00:00Z',
  };
}

function makeProviders({ queryClient }: { queryClient: QueryClient }) {
  const notify = vi.fn();
  const authValue: AuthContextValue = {
    user: buildUser('it-admin' as UserRole),
    isAuthenticated: true,
    isLoading: false,
    login: vi.fn().mockResolvedValue({ user: buildUser('it-admin' as UserRole), needs_two_factor: false }),
    verifyTwoFactor: vi.fn(),
    logout: vi.fn().mockResolvedValue(undefined),
    changePassword: vi.fn().mockResolvedValue(buildUser('it-admin' as UserRole)),
    signIn: vi.fn(),
  };

  return ({ children }: { children: React.ReactNode }) => (
    <AuthContext.Provider value={authValue}>
      <QueryClientProvider client={queryClient}>
        <MemoryRouter initialEntries={['/users']}>
          <Routes>
            <Route element={<Outlet context={{ notify } satisfies LayoutContext} />}>
              <Route path="/users" element={children} />
            </Route>
          </Routes>
        </MemoryRouter>
      </QueryClientProvider>
    </AuthContext.Provider>
  );
}

describe('UsersPage role tabs and role cards', () => {
  let queryClient: QueryClient;

  beforeEach(() => {
    queryClient = new QueryClient({
      defaultOptions: {
        queries: { retry: false, gcTime: Infinity },
        mutations: { retry: false },
      },
    });
  });

  it('renders the role tabs with the correct labels', () => {
    render(
      <UsersPage />,
      { wrapper: makeProviders({ queryClient }) },
    );

    const tablist = screen.getByRole('tablist', { name: /filter by role/i });
    const tabs = within(tablist).getAllByRole('tab');

    expect(tabs).toHaveLength(5);
    expect(tabs.map((tab) => tab.textContent?.trim())).toEqual([
      'All',
      'Superadmins (IT)',
      'Exam Moderators',
      'Examiners',
      'Invigilators',
    ]);
  });
});
