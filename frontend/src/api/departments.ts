import apiClient from './client';
import type {
  ApiSuccessResponse,
  Department,
  PaginatedResponse,
} from '@/types';

export interface ListDepartmentsParams {
  page?: number;
  per_page?: number;
}

export async function listDepartments(
  params: ListDepartmentsParams = {},
): Promise<PaginatedResponse<Department>> {
  const { data } = await apiClient.get<PaginatedResponse<Department>>('/departments', { params });
  return data;
}

export interface DepartmentFormInput {
  directorate_id: number;
  name: string;
  code: string;
  description: string;
  status: 'active' | 'inactive';
}

export async function createDepartment(
  payload: DepartmentFormInput,
): Promise<Department> {
  const { data } = await apiClient.post<ApiSuccessResponse<Department>>(
    '/departments',
    payload,
  );
  return data.data;
}

export async function updateDepartment(
  id: number,
  payload: Partial<DepartmentFormInput>,
): Promise<Department> {
  const { data } = await apiClient.put<ApiSuccessResponse<Department>>(
    `/departments/${id}`,
    payload,
  );
  return data.data;
}

export async function deleteDepartment(id: number): Promise<void> {
  await apiClient.delete(`/departments/${id}`);
}
