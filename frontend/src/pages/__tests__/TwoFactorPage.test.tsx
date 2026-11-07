import { beforeEach, describe, expect, it, vi } from 'vitest';
import { render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { MemoryRouter, Route, Routes } from 'react-router-dom';
import { TwoFactorPage } from '@/pages/TwoFactorPage';
import type { TwoFactorLocationState } from '@/pages/TwoFactorPage';
import { AuthContext } from '@/context/AuthContext';
import type { AuthContextValue } from '@/context/AuthContext';
import * as authApi from '@/api/auth';
import type { User } from '@/types';

// The passkey ceremonies go through the axios client (the layer
// DepartmentPage also mocks), so the REAL passkey.ts runs and the test can
// assert on what the browser's navigator.credentials actually received.
const { post, credGet, credCreate } = vi.hoisted(() => ({
  post: vi.fn(),
  credGet: vi.fn(),
  credCreate: vi.fn(),
}));

vi.mock('@/api/client', () => ({
  default: {
    get: vi.fn(),
    post,
    put: vi.fn(),
    delete: vi.fn(),
  },
  ensureCsrfCookie: vi.fn(),
}));

const signedInUser: User = {
  id: 1,
  name: 'Staff Member',
  email: 'staff@ecg.test',
  staff_id: null,
  role: 'examiner',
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
    signIn: vi.fn(),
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

/** The browser hands back ArrayBuffers; toBase64Url only needs their bytes. */
function ab(bytes: number[]) {
  return new Uint8Array(bytes).buffer;
}

/** Answers every POST the passkey sign-in and enrolment ceremonies make. */
function mockPasskeyRoutes() {
  post.mockImplementation(async (url: string) => {
    if (url === '/login/passkey/options' || url === '/login/passkey/register/options') {
      return {
        data: {
          success: true,
          data: {
            public_key: {
              challenge: 'Y2hhbGxlbmdl',
              rpId: 'localhost',
              userVerification: 'required',
              hints: ['hybrid', 'client-device'],
            },
            challenge_token: 'passkey-token',
            expires_in: 300,
          },
        },
      };
    }
    if (url === '/login/passkey/verify' || url === '/login/passkey/register/verify') {
      return { data: { success: true, data: { user: signedInUser } } };
    }
    throw new Error(`unexpected request: ${url}`);
  });
}

/** jsdom has no WebAuthn; provide just enough for isWebAuthnAvailable + create/get. */
function stubPasskeyNavigator() {
  Object.defineProperty(window, 'PublicKeyCredential', { configurable: true, value: class {} });
  Object.defineProperty(navigator, 'credentials', {
    configurable: true,
    value: { get: credGet, create: credCreate },
  });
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

    expect(screen.getByRole('heading', { name: /secure your account/i })).toBeInTheDocument();
    expect(await screen.findByAltText(/qr code/i)).toHaveAttribute(
      'src',
      'data:image/svg+xml;base64,PHN2Zy8+',
    );
    expect(authApi.fetchTwoFactorSetup).toHaveBeenCalledWith('challenge-1');
    expect(screen.getByText('ABCD EFGH IJKL MNOP QRST UVWX YZ23 4567')).toBeInTheDocument();
  });

  it('links the authenticator at first sign-in, when no app is enrolled yet', async () => {
    const user = userEvent.setup();
    vi.spyOn(authApi, 'fetchTwoFactorSetup').mockResolvedValue({
      qr_code: 'data:image/svg+xml;base64,PHN2Zy8+',
      secret: 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567',
      account: 'staff@ecg.test',
      issuer: 'ECG Exam System',
    });
    const verify = vi.fn().mockResolvedValue(signedInUser);
    // What the real password step sends for a new account: nothing enrolled.
    renderPage(
      { challengeToken: 'challenge-1', setupRequired: true, passkeyAvailable: false, totpAvailable: false },
      verify,
    );

    await screen.findByAltText(/qr code/i);
    await user.click(screen.getByLabelText('Digit 1 of 6'));
    await user.paste('123456');
    await user.click(screen.getByRole('button', { name: /link and continue/i }));

    expect(verify).toHaveBeenCalledWith('challenge-1', '123456');
    expect(await screen.findByRole('heading', { name: /you're verified/i })).toBeInTheDocument();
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

  it('offers both passkey choices and opens the QR (hybrid) ceremony', async () => {
    const user = userEvent.setup();
    mockPasskeyRoutes();
    stubPasskeyNavigator();
    credGet.mockResolvedValue({
      id: 'cred-1',
      response: {
        clientDataJSON: ab([1, 2, 3]),
        authenticatorData: ab([4, 5]),
        signature: ab([6, 7]),
      },
    });

    const { signIn } = renderPage({ challengeToken: 'challenge-1', setupRequired: false, passkeyAvailable: true });

    expect(screen.getByRole('button', { name: 'Sign in with QR code' })).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Use this device' })).toBeInTheDocument();

    await user.click(screen.getByRole('button', { name: 'Sign in with QR code' }));

    await waitFor(() => expect(credGet).toHaveBeenCalled());
    const passed = credGet.mock.calls[0][0] as { publicKey: { hints?: string[] } };
    expect(passed.publicKey.hints).toEqual(['hybrid']);
    expect(await screen.findByRole('heading', { name: /you're verified/i })).toBeInTheDocument();
    // The adopted user is what the route guard reads; without this the
    // countdown navigation would bounce straight back to /login.
    expect(signIn).toHaveBeenCalledWith(signedInUser);
  });

  it('opens the this-device ceremony from the second choice', async () => {
    const user = userEvent.setup();
    mockPasskeyRoutes();
    stubPasskeyNavigator();
    credGet.mockResolvedValue({
      id: 'cred-1',
      response: {
        clientDataJSON: ab([1, 2, 3]),
        authenticatorData: ab([4, 5]),
        signature: ab([6, 7]),
      },
    });

    const { signIn } = renderPage({ challengeToken: 'challenge-1', setupRequired: false, passkeyAvailable: true });

    await user.click(screen.getByRole('button', { name: 'Use this device' }));

    await waitFor(() => expect(credGet).toHaveBeenCalled());
    const passed = credGet.mock.calls[0][0] as { publicKey: { hints?: string[] } };
    expect(passed.publicKey.hints).toEqual(['client-device']);
    expect(await screen.findByRole('heading', { name: /you're verified/i })).toBeInTheDocument();
    // The adopted user is what the route guard reads; without this the
    // countdown navigation would bounce straight back to /login.
    expect(signIn).toHaveBeenCalledWith(signedInUser);
  });

  it('offers both setup choices at first sign-in and enrols on this device', async () => {
    const user = userEvent.setup();
    mockPasskeyRoutes();
    stubPasskeyNavigator();
    vi.spyOn(authApi, 'fetchTwoFactorSetup').mockResolvedValue({
      qr_code: 'data:image/svg+xml;base64,PHN2Zy8+',
      secret: 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567',
      account: 'staff@ecg.test',
      issuer: 'ECG Exam System',
    });
    credCreate.mockResolvedValue({
      response: { clientDataJSON: ab([1]), attestationObject: ab([2]) },
    });

    const { signIn } = renderPage({ challengeToken: 'challenge-1', setupRequired: true });

    expect(screen.getByRole('button', { name: 'Set up with QR code' })).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Set up on this device' })).toBeInTheDocument();

    await user.click(screen.getByRole('button', { name: 'Set up on this device' }));

    await waitFor(() => expect(credCreate).toHaveBeenCalled());
    const passed = credCreate.mock.calls[0][0] as { publicKey: { hints?: string[] } };
    expect(passed.publicKey.hints).toEqual(['client-device']);
    expect(await screen.findByRole('heading', { name: /you're verified/i })).toBeInTheDocument();
    // The adopted user is what the route guard reads; without this the
    // countdown navigation would bounce straight back to /login.
    expect(signIn).toHaveBeenCalledWith(signedInUser);
  });

  it('does not ask passkey-only accounts for an authenticator code', () => {
    stubPasskeyNavigator();
    renderPage({
      challengeToken: 'challenge-1',
      setupRequired: false,
      passkeyAvailable: true,
      totpAvailable: false,
    });

    // Both passkey choices are offered; the code entry that a passkey-only
    // account could never satisfy is not.
    expect(screen.getByRole('button', { name: 'Sign in with QR code' })).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Use this device' })).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: /verify code/i })).not.toBeInTheDocument();
    expect(screen.queryByLabelText('Digit 1 of 6')).not.toBeInTheDocument();
    expect(screen.getByText('Use your passkey to continue.')).toBeInTheDocument();
  });
});
