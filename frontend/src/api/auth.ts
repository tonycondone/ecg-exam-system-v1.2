import apiClient, { ensureCsrfCookie } from './client';
import type { ApiSuccessResponse, User } from '@/types';

export interface LoginPayload {
  email: string;
  password: string;
}

/**
 * Logs in via Sanctum SPA auth. Must first obtain the CSRF cookie, then
 * POST credentials to the stateful `/login` route. Note there is no
 * `/auth` prefix on the backend (see routes/api.php: `/login`, `/logout`,
 * `/me` live directly under `/api/v1`), and `AuthController::login`
 * returns `{ data: { user: UserResource } }`, not the user directly.
 */
/**
 * With two-factor authentication on, a correct password does not sign the
 * user in: the backend returns a short-lived challenge that must be
 * completed with an authenticator code (`verifyTwoFactor`). No session
 * exists until then.
 */
export interface TwoFactorChallenge {
  two_factor_required: true;
  setup_required: boolean;
  /** True when the account already has a passkey, so the sign-in screen can offer it instead of the code. */
  passkey_available: boolean;
  /** True only when a TOTP authenticator is enrolled; passkey-only accounts must not be asked for a code. */
  totp_available: boolean;
  challenge_token: string;
  expires_in: number;
}

export type LoginResult = { user: User } | TwoFactorChallenge;

export function isTwoFactorChallenge(result: LoginResult | undefined): result is TwoFactorChallenge {
  return !!result && 'two_factor_required' in result && result.two_factor_required;
}

export async function login(payload: LoginPayload): Promise<LoginResult> {
  await ensureCsrfCookie();
  const { data } = await apiClient.post<ApiSuccessResponse<LoginResult>>('/login', payload);
  return data.data;
}

export interface TwoFactorSetup {
  /** QR code as an SVG data URI, ready for an <img src>. */
  qr_code: string;
  /** Base32 key for typing into the app when the QR code can't be scanned. */
  secret: string;
  account: string;
  issuer: string;
}

export async function fetchTwoFactorSetup(challengeToken: string): Promise<TwoFactorSetup> {
  const { data } = await apiClient.post<ApiSuccessResponse<TwoFactorSetup>>(
    '/login/two-factor/setup',
    { challenge_token: challengeToken },
  );
  return data.data;
}

/** Second sign-in step: only a valid code starts the session. */
export async function verifyTwoFactor(challengeToken: string, code: string): Promise<User> {
  const { data } = await apiClient.post<ApiSuccessResponse<{ user: User }>>('/login/two-factor', {
    challenge_token: challengeToken,
    code,
  });
  return data.data.user;
}

export async function logout(): Promise<void> {
  await apiClient.post('/logout');
}

export interface ChangePasswordPayload {
  current_password: string;
  password: string;
  password_confirmation: string;
}

/**
 * Replaces the temporary password an IT admin issued. The backend only
 * accepts this while `user.must_change_password` is true.
 */
export async function changeTemporaryPassword(payload: ChangePasswordPayload): Promise<User> {
  const { data } = await apiClient.post<ApiSuccessResponse<User>>('/me/password', payload);
  return data.data;
}

export async function fetchCurrentUser(): Promise<User> {
  const { data } = await apiClient.get<ApiSuccessResponse<User>>('/me');
  return data.data;
}
