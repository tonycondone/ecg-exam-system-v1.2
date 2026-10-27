/**
 * Shared API envelope and pagination types used across all endpoints.
 */

export interface ApiSuccessResponse<T> {
  success: true;
  message: string;
  data: T;
}

export interface ApiErrorResponse {
  success: false;
  message: string;
  errors?: Record<string, string[]>;
}

export type ApiResponse<T> = ApiSuccessResponse<T> | ApiErrorResponse;

export interface PaginationMeta {
  current_page: number;
  from: number | null;
  last_page: number;
  per_page: number;
  to: number | null;
  total: number;
}

export interface PaginationLinks {
  first: string | null;
  last: string | null;
  prev: string | null;
  next: string | null;
}

export interface PaginatedResponse<T> {
  success: true;
  message: string;
  data: T[];
  meta: PaginationMeta;
  links: PaginationLinks;
}

export interface ApiError extends Error {
  status?: number;
  errors?: Record<string, string[]>;
  /** Sent with a wrong 2FA code: tries left before the account locks. */
  attemptsLeft?: number;
  /** A machine-readable reason, e.g. "signed_in_elsewhere" for quiz candidates. */
  code?: string;
}
