import { afterAll, beforeAll, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen, within } from '@testing-library/react';
import { MemoryRouter, Route, Routes } from 'react-router-dom';
import { setTheme as setUi5Theme } from '@ui5/webcomponents-base/dist/config/Theme.js';
import { AppLayout } from '@/components/AppLayout';

// UI5's theme switch loads theme files; the test only checks it is asked to switch.
vi.mock('@ui5/webcomponents-base/dist/config/Theme.js', () => ({ setTheme: vi.fn().mockResolvedValue(undefined) }));
import { AuthContext } from '@/context/AuthContext';
import type { AuthContextValue } from '@/context/AuthContext';
import type { User, UserRole } from '@/types';

function buildUser(role: UserRole): User {
  return {
    id: 1,
    name: 'Ivy Admin',
    email: 'ivy@ecg.test',
    staff_id: null,
    role,
    status: 'active',
    locked_at: null,
    failed_login_attempts: 0,
    must_change_password: false,
    two_factor_enabled: true,
    directorate_id: 1,
    created_at: '2026-01-01T00:00:00Z',
    updated_at: '2026-01-01T00:00:00Z',
  };
}

function renderLayout(role: UserRole) {
  const authValue: AuthContextValue = {
    user: buildUser(role),
    isAuthenticated: true,
    isLoading: false,
    login: vi.fn(),
    verifyTwoFactor: vi.fn(),
    logout: vi.fn().mockResolvedValue(undefined),
    changePassword: vi.fn(),
    signIn: vi.fn(),
  };

  render(
    <MemoryRouter initialEntries={['/dashboard']}>
      <AuthContext.Provider value={authValue}>
        <Routes>
          <Route element={<AppLayout />}>
            <Route path="/dashboard" element={<p>Dashboard body</p>} />
          </Route>
        </Routes>
      </AuthContext.Provider>
    </MemoryRouter>,
  );

  return within(screen.getByRole('navigation'));
}

describe('AppLayout', () => {
  beforeAll(() => {
    // jsdom has no matchMedia; the layout uses it to tell phones from desktops.
    vi.stubGlobal('matchMedia', (query: string) => ({
      matches: false,
      media: query,
      addEventListener: vi.fn(),
      removeEventListener: vi.fn(),
    }));
  });

  afterAll(() => {
    vi.unstubAllGlobals();
  });

  it('gives IT admins the account console menu and no question pages', () => {
    const nav = renderLayout('superadmin');

    for (const label of ['Dashboard', 'Users', 'Directorates', 'Job roles', 'Activity log', 'Sign-in history', 'Account settings']) {
      expect(nav.getByRole('link', { name: label })).toBeInTheDocument();
    }
    expect(nav.queryByRole('link', { name: 'Questions' })).not.toBeInTheDocument();
    expect(nav.queryByRole('link', { name: 'Question bank' })).not.toBeInTheDocument();
    expect(screen.getByRole('group', { name: 'Chart period' })).toBeInTheDocument();
  });

  it('gives admins their own questions only', () => {
    const nav = renderLayout('examiner');

    for (const label of ['Dashboard', 'My questions', 'New question']) {
      expect(nav.getByRole('link', { name: label })).toBeInTheDocument();
    }
    for (const label of ['Pipeline', 'Approvals', 'Question bank', 'Question sets', 'Users']) {
      expect(nav.queryByRole('link', { name: label })).not.toBeInTheDocument();
    }
    expect(screen.queryByRole('group', { name: 'Chart period' })).not.toBeInTheDocument();
  });

  it('lets every role switch to dark mode', async () => {
    for (const role of ['examiner', 'moderator', 'superadmin'] as UserRole[]) {
      localStorage.setItem('theme', 'light');
      renderLayout(role);

      fireEvent.click(screen.getByRole('button', { name: 'Switch to dark mode' }));
      expect(document.documentElement.dataset.theme).toBe('dark');
      expect(setUi5Theme).toHaveBeenLastCalledWith('sap_horizon_dark');
      cleanup();
    }
    localStorage.removeItem('theme');
    document.documentElement.dataset.theme = 'light';
  });

  it('gives superadmins review, the bank and question sets', () => {
    const nav = renderLayout('moderator');

    for (const label of ['Dashboard', 'Questions', 'New question', 'Approvals', 'Question bank', 'Question sets']) {
      expect(nav.getByRole('link', { name: label })).toBeInTheDocument();
    }
    expect(nav.queryByRole('link', { name: 'Users' })).not.toBeInTheDocument();
  });
});
