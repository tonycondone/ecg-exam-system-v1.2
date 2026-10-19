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

/**
 * `/departments` embeds the paginator under `data` (same shape as
 * `/directorates`), while pages consume the flat `{ data: T[], meta }`
 * form — normalise it here so the table always receives rows.
 */
interface DepartmentsBody extends Omit<PaginatedResponse<Department>, 'data'> {
  data: Department[] | { data: Department[] };
}

export async function listDepartments(
  params: ListDepartmentsParams = {},
): Promise<PaginatedResponse<Department>> {
  const { data } = await apiClient.get<DepartmentsBody>('/departments', { params });
  const rows = Array.isArray(data.data) ? data.data : (data.data?.data ?? []);
  return { ...data, data: rows };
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
