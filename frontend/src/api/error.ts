import type { ApiError } from '@/types';

/** Narrow an unknown caught error into the ApiError shape client.ts produces. */
export function isApiError(error: unknown): error is ApiError {
  return (
    error instanceof Error &&
    ('status' in error || 'errors' in error)
  );
}
