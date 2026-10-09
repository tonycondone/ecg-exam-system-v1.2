import apiClient from './client';
import type { ApiSuccessResponse, Directorate, PaginatedResponse, User, UserRole } from '@/types';

export interface ListUsersParams {
  role?: UserRole;
  directorate_id?: number;
  search?: string;
  page?: number;
  per_page?: number;
}

export async function listUsers(params: ListUsersParams = {}): Promise<PaginatedResponse<User>> {
  const { data } = await apiClient.get<PaginatedResponse<User>>('/users', { params });
  return data;
}

export interface UserFormInput {
  name: string;
  email: string;
  role: UserRole;
  directorate_id?: number | null;
  job_role_id?: number | null;
  password?: string;
}

export async function createUser(payload: UserFormInput): Promise<User> {
  const { data } = await apiClient.post<ApiSuccessResponse<User>>('/users', payload);
  return data.data;
}

export async function updateUser(id: number, payload: Partial<UserFormInput>): Promise<User> {
  const { data } = await apiClient.put<ApiSuccessResponse<User>>(`/users/${id}`, payload);
  return data.data;
}

export async function deleteUser(id: number): Promise<void> {
  await apiClient.delete(`/users/${id}`);
}

export async function listDirectorates(): Promise<Directorate[]> {
  const { data } = await apiClient.get<ApiSuccessResponse<Directorate[]>>('/directorates');
  return data.data;
}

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
