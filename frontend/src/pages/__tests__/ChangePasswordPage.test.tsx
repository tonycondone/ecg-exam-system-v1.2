import { describe, expect, it, vi } from 'vitest';
import { render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { MemoryRouter, Route, Routes } from 'react-router-dom';
import { ChangePasswordPage } from '@/pages/ChangePasswordPage';
import { ProtectedRoute } from '@/components/ProtectedRoute';
import { AuthContext } from '@/context/AuthContext';
import type { AuthContextValue } from '@/context/AuthContext';
import type { User } from '@/types';

function buildUser(mustChange: boolean): User {
  return {
    id: 1,
    name: 'New Starter',
    email: 'new.starter@ecg.test',
    staff_id: null,
    role: 'examiner',
    status: 'active',
    locked_at: null,
    failed_login_attempts: 0,
    must_change_password: mustChange,
    two_factor_enabled: true,
    directorate_id: null,
    created_at: '2026-01-01T00:00:00Z',
    updated_at: '2026-01-01T00:00:00Z',
  };
}

function renderAt(path: string, mustChange: boolean) {
  const authValue: AuthContextValue = {
    user: buildUser(mustChange),
    isAuthenticated: true,
    isLoading: false,
    login: vi.fn(),
    verifyTwoFactor: vi.fn(),
    logout: vi.fn().mockResolvedValue(undefined),
    changePassword: vi.fn().mockResolvedValue(buildUser(false)),
    signIn: vi.fn(),
  };

  render(
    <MemoryRouter initialEntries={[path]}>
      <AuthContext.Provider value={authValue}>
        <Routes>
          <Route
            path="/change-password"
            element={
              <ProtectedRoute>
                <ChangePasswordPage />
              </ProtectedRoute>
            }
          />
          <Route
            path="/dashboard"
            element={
              <ProtectedRoute>
                <p>Dashboard</p>
              </ProtectedRoute>
            }
          />
        </Routes>
      </AuthContext.Provider>
    </MemoryRouter>,
  );

  return authValue;
}

describe('ChangePasswordPage', () => {
  it('sends a user on a temporary password to the change-password screen', () => {
    renderAt('/dashboard', true);

    expect(screen.getByRole('heading', { name: /choose your password/i })).toBeInTheDocument();
    expect(screen.queryByText('Dashboard')).not.toBeInTheDocument();
  });

  it('is not reachable without a temporary password', () => {
    renderAt('/change-password', false);

    expect(screen.getByText('Dashboard')).toBeInTheDocument();
  });

  it('rejects a confirmation that does not match', async () => {
    const user = userEvent.setup();
    const authValue = renderAt('/change-password', true);

    await user.type(screen.getByLabelText(/temporary password/i), 'TempPassword1');
    await user.type(screen.getByLabelText(/^new password/i), 'MyOwnPassword9');
    await user.type(screen.getByLabelText(/type it again/i), 'SomethingElse9');
    await user.click(screen.getByRole('button', { name: /save password/i }));

    await waitFor(() => {
      expect(screen.getByText(/passwords don't match/i)).toBeInTheDocument();
    });
    expect(authValue.changePassword).not.toHaveBeenCalled();
  });

  it('explains the password rules when the new password is too weak', async () => {
    const user = userEvent.setup();
    const authValue = renderAt('/change-password', true);

    await user.type(screen.getByLabelText(/temporary password/i), 'TempPassword1');
    await user.type(screen.getByLabelText(/^new password/i), 'alllowercase1');
    await user.type(screen.getByLabelText(/type it again/i), 'alllowercase1');
    await user.click(screen.getByRole('button', { name: /save password/i }));

    await waitFor(() => {
      expect(screen.getByText(/must contain an uppercase letter/i)).toBeInTheDocument();
    });
    expect(authValue.changePassword).not.toHaveBeenCalled();
  });

  it('submits the new password', async () => {
    const user = userEvent.setup();
    const authValue = renderAt('/change-password', true);

    await user.type(screen.getByLabelText(/temporary password/i), 'TempPassword1');
    await user.type(screen.getByLabelText(/^new password/i), 'MyOwnPassword9');
    await user.type(screen.getByLabelText(/type it again/i), 'MyOwnPassword9');
    await user.click(screen.getByRole('button', { name: /save password/i }));

    await waitFor(() => {
      expect(authValue.changePassword).toHaveBeenCalledWith({
        current_password: 'TempPassword1',
        password: 'MyOwnPassword9',
        password_confirmation: 'MyOwnPassword9',
      });
    });
  });
});
