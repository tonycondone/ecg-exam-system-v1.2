import apiClient from './client';
import type {
  AccountStatus,
  ApiSuccessResponse,
  Directorate,
  PaginatedResponse,
  User,
  UserRole,
} from '@/types';

export interface ListUsersParams {
  role?: UserRole;
  status?: AccountStatus;
  directorate_id?: number;
  search?: string;
  page?: number;
  per_page?: number;
}

/** The user list also carries per-role totals for the role tabs. */
export type UserListResponse = PaginatedResponse<User> & { counts?: Partial<Record<UserRole, number>> };

export async function listUsers(params: ListUsersParams = {}): Promise<UserListResponse> {
  const { data } = await apiClient.get<UserListResponse>('/users', { params });
  return data;
}

export interface UserFormInput {
  name: string;
  email: string;
  staff_id?: string | null;
  role: UserRole;
  directorate_id?: number | null;
  password?: string;
  /** IT admins only: deactivate ('inactive') or reactivate ('active'). */
  status?: 'active' | 'inactive';
}

export async function createUser(payload: UserFormInput): Promise<User> {
  const { data } = await apiClient.post<ApiSuccessResponse<User>>('/users', payload);
  return data.data;
}

export async function updateUser(id: number, payload: Partial<UserFormInput>): Promise<User> {
  const { data } = await apiClient.put<ApiSuccessResponse<User>>(`/users/${id}`, payload);
  return data.data;
}

/** IT admin issues a temporary password the user must replace on next login. */
export async function resetUserPassword(id: number, password: string): Promise<User> {
  const { data } = await apiClient.post<ApiSuccessResponse<User>>(`/users/${id}/reset-password`, {
    password,
  });
  return data.data;
}

/** IT admin removes the user's authenticator (lost phone); they re-enrol at next login. */
export async function resetUserTwoFactor(id: number): Promise<User> {
  const { data } = await apiClient.post<ApiSuccessResponse<User>>(`/users/${id}/reset-two-factor`);
  return data.data;
}

export async function unlockUser(id: number): Promise<User> {
  const { data } = await apiClient.post<ApiSuccessResponse<User>>(`/users/${id}/unlock`);
  return data.data;
}

export async function deleteUser(id: number): Promise<void> {
  await apiClient.delete(`/users/${id}`);
}

// The backend returns directorates paginated; this unwraps the list
// (it previously returned the paginator object itself).
export { listDirectorates } from './taxonomy';

export interface DirectorateFormInput {
  name: string;
  code: string;
}

export async function createDirectorate(payload: DirectorateFormInput): Promise<Directorate> {
  const { data } = await apiClient.post<ApiSuccessResponse<Directorate>>(
    '/directorates',
    payload,
  );
  return data.data;
}

export async function updateDirectorate(
  id: number,
  payload: Partial<DirectorateFormInput>,
): Promise<Directorate> {
  const { data } = await apiClient.put<ApiSuccessResponse<Directorate>>(
    `/directorates/${id}`,
    payload,
  );
  return data.data;
}

export async function deleteDirectorate(id: number): Promise<void> {
  await apiClient.delete(`/directorates/${id}`);
}
