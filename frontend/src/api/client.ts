import axios, { AxiosError } from 'axios';
import type { ApiError } from '@/types';

/**
 * Shared Axios instance configured for Laravel Sanctum SPA (cookie-based)
 * authentication.
 *
 * - `withCredentials: true` ensures the `laravel_session` and `XSRF-TOKEN`
 *   cookies are sent with every request.
 * - `withXSRFToken: true` tells Axios to read the `XSRF-TOKEN` cookie and
 *   automatically attach it as the `X-XSRF-TOKEN` header on every request,
 *   which is what Sanctum expects for CSRF protection.
 */
export const apiClient = axios.create({
  baseURL: import.meta.env.VITE_API_BASE_URL ?? '/api/v1',
  withCredentials: true,
  withXSRFToken: true,
  xsrfCookieName: 'XSRF-TOKEN',
  xsrfHeaderName: 'X-XSRF-TOKEN',
  headers: {
    Accept: 'application/json',
  },
});

/**
 * Sanctum requires the SPA to first hit the `/sanctum/csrf-cookie` endpoint
 * (on the stateful web app domain, not the `/api` prefix) so the browser
 * receives the `XSRF-TOKEN` cookie before any state-changing request.
 */
export async function ensureCsrfCookie(): Promise<void> {
  const sanctumBase = (import.meta.env.VITE_API_BASE_URL ?? '/api/v1').replace(/\/api\/v1\/?$/, '');
  await axios.get(`${sanctumBase}/sanctum/csrf-cookie`, { withCredentials: true });
}

/** The candidate quiz pages (not the staff /quizzes pages). */
export const isCandidatePath = (pathname: string) => /^\/quiz(\/|$)/.test(pathname);

function normalizeError(error: AxiosError): ApiError {
  const responseData = error.response?.data as
    | { message?: string; errors?: Record<string, string[]>; attempts_left?: number; code?: string }
    | undefined;

  const normalized: ApiError = Object.assign(
    new Error(responseData?.message ?? error.message ?? 'An unexpected error occurred.'),
    {
      status: error.response?.status,
      errors: responseData?.errors,
      attemptsLeft: responseData?.attempts_left,
      code: responseData?.code,
    },
  );

  return normalized;
}

apiClient.interceptors.response.use(
  (response) => response,
  (error: AxiosError) => {
    if (error.response?.status === 401) {
      // Session expired or not authenticated - send the user back to login,
      // unless we're already there to avoid redirect loops.
      // (/login/verify handles its own 401 - an expired 2FA challenge.)
      // Quiz candidates (/quiz, /quiz/...) aren't staff: their pages handle it.
      if (
        typeof window !== 'undefined' &&
        !window.location.pathname.startsWith('/login') &&
        !isCandidatePath(window.location.pathname)
      ) {
        window.location.href = '/login';
      }
    }

    // Backend refuses everything except /me, /me/password and /logout while
    // the user is on a temporary password - send them to replace it.
    const code = (error.response?.data as { code?: string } | undefined)?.code;
    if (
      error.response?.status === 403 &&
      code === 'password_change_required' &&
      typeof window !== 'undefined' &&
      window.location.pathname !== '/change-password'
    ) {
      window.location.href = '/change-password';
    }

    return Promise.reject(normalizeError(error));
  },
);

export default apiClient;
