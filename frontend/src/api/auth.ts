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
export async function login(payload: LoginPayload): Promise<User> {
  await ensureCsrfCookie();
  const { data } = await apiClient.post<ApiSuccessResponse<{ user: User }>>('/login', payload);
  return data.data.user;
}

export async function logout(): Promise<void> {
  await apiClient.post('/logout');
}

export async function fetchCurrentUser(): Promise<User> {
  const { data } = await apiClient.get<ApiSuccessResponse<User>>('/me');
  return data.data;
}
