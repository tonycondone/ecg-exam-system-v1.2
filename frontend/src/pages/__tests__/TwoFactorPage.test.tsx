import { beforeEach, describe, expect, it, vi } from 'vitest';
import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { MemoryRouter, Route, Routes } from 'react-router-dom';
import { TwoFactorPage } from '@/pages/TwoFactorPage';
import type { TwoFactorLocationState } from '@/pages/TwoFactorPage';
import { AuthContext } from '@/context/AuthContext';
import type { AuthContextValue } from '@/context/AuthContext';
import * as authApi from '@/api/auth';
import type { User } from '@/types';

const signedInUser: User = {
  id: 1,
  name: 'Staff Member',
  email: 'staff@ecg.test',
  staff_id: null,
  role: 'admin',
  status: 'active',
  locked_at: null,
  failed_login_attempts: 0,
  must_change_password: false,
  two_factor_enabled: true,
  directorate_id: null,
  created_at: '2026-01-01T00:00:00Z',
  updated_at: '2026-01-01T00:00:00Z',
};

function renderPage(state: TwoFactorLocationState | null, verify = vi.fn()) {
  const authValue: AuthContextValue = {
    user: null,
    isAuthenticated: false,
    isLoading: false,
    login: vi.fn(),
    verifyTwoFactor: verify,
    logout: vi.fn(),
    changePassword: vi.fn(),
  };

  render(
    <MemoryRouter initialEntries={[{ pathname: '/login/verify', state }]}>
      <AuthContext.Provider value={authValue}>
        <Routes>
          <Route path="/login/verify" element={<TwoFactorPage />} />
          <Route path="/login" element={<p>Login page</p>} />
          <Route path="/dashboard" element={<p>Dashboard</p>} />
        </Routes>
      </AuthContext.Provider>
    </MemoryRouter>,
  );

  return authValue;
}

describe('TwoFactorPage', () => {
  beforeEach(() => {
    vi.restoreAllMocks();
  });

  it('sends the user back to login without a challenge (e.g. page refresh)', () => {
    renderPage(null);

    expect(screen.getByText('Login page')).toBeInTheDocument();
  });

  it('shows the QR code for first-time setup with Microsoft Authenticator', async () => {
    vi.spyOn(authApi, 'fetchTwoFactorSetup').mockResolvedValue({
      qr_code: 'data:image/svg+xml;base64,PHN2Zy8+',
      secret: 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567',
      account: 'staff@ecg.test',
      issuer: 'ECG Exam System',
    });

    renderPage({ challengeToken: 'challenge-1', setupRequired: true });

    expect(screen.getByRole('heading', { name: /link your authenticator/i })).toBeInTheDocument();
    expect(await screen.findByAltText(/qr code/i)).toHaveAttribute(
      'src',
      'data:image/svg+xml;base64,PHN2Zy8+',
    );
    expect(authApi.fetchTwoFactorSetup).toHaveBeenCalledWith('challenge-1');
    expect(screen.getByText('ABCD EFGH IJKL MNOP QRST UVWX YZ23 4567')).toBeInTheDocument();
  });

  it('keeps Verify disabled until all six digits are entered', async () => {
    const user = userEvent.setup();
    renderPage({ challengeToken: 'challenge-1', setupRequired: false });

    const verifyButton = screen.getByRole('button', { name: /verify code/i });
    await user.type(screen.getByLabelText('Digit 1 of 6'), '123');
    expect(verifyButton).toBeDisabled();

    // Letters are ignored; the code only fills with digits.
    await user.type(screen.getByLabelText('Digit 4 of 6'), 'a45x6');
    expect(verifyButton).toBeEnabled();
  });

  it('fills all six boxes from a pasted code', async () => {
    const user = userEvent.setup();
    renderPage({ challengeToken: 'challenge-1', setupRequired: false });

    await user.click(screen.getByLabelText('Digit 1 of 6'));
    await user.paste('654321');

    expect(screen.getByLabelText('Digit 6 of 6')).toHaveValue('1');
    expect(screen.getByRole('button', { name: /verify code/i })).toBeEnabled();
  });

  it('signs in only after the code is verified', async () => {
    const user = userEvent.setup();
    const verify = vi.fn().mockResolvedValue(signedInUser);
    renderPage({ challengeToken: 'challenge-1', setupRequired: false }, verify);

    await user.type(screen.getByLabelText('Digit 1 of 6'), '123456');
    await user.click(screen.getByRole('button', { name: /verify code/i }));

    expect(await screen.findByRole('heading', { name: /you're verified/i })).toBeInTheDocument();
    expect(verify).toHaveBeenCalledWith('challenge-1', '123456');

    await user.click(screen.getByRole('button', { name: /continue/i }));
    expect(screen.getByText('Dashboard')).toBeInTheDocument();
  });

  it('shows how many attempts are left after a wrong code', async () => {
    const user = userEvent.setup();
    const verify = vi.fn().mockRejectedValue(
      Object.assign(new Error('The given data was invalid.'), {
        status: 422,
        errors: { code: ['That code is incorrect or has expired.'] },
        attemptsLeft: 2,
      }),
    );
    renderPage({ challengeToken: 'challenge-1', setupRequired: false }, verify);

    await user.type(screen.getByLabelText('Digit 1 of 6'), '000000');
    await user.click(screen.getByRole('button', { name: /verify code/i }));

    expect(await screen.findByRole('heading', { name: /code not accepted/i })).toBeInTheDocument();
    expect(screen.getByText(/2 attempts left before your account locks/i)).toBeInTheDocument();

    await user.click(screen.getByRole('button', { name: /try again/i }));
    expect(screen.getByRole('heading', { name: /verify it's you/i })).toBeInTheDocument();
  });

  it('explains when the account has been locked', async () => {
    const user = userEvent.setup();
    const verify = vi.fn().mockRejectedValue(
      Object.assign(new Error('Account locked after too many failed login attempts.'), { status: 423 }),
    );
    renderPage({ challengeToken: 'challenge-1', setupRequired: false }, verify);

    await user.type(screen.getByLabelText('Digit 1 of 6'), '000000');
    await user.click(screen.getByRole('button', { name: /verify code/i }));

    expect(await screen.findByRole('heading', { name: /account locked/i })).toBeInTheDocument();
    expect(screen.getByRole('link', { name: /back to log in/i })).toBeInTheDocument();
  });
});
