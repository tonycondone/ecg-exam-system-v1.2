import apiClient from './client';
import type { Directorate, JobRole, Subject } from '@/types';

/**
 * The question bank's structure: Directorate -> Job role -> Subject.
 *
 * These backend list endpoints return a paginator inside the success
 * envelope ({ data: { data: [...] } }), so each helper unwraps it and asks
 * for a page large enough to hold the whole list.
 */
interface PaginatorEnvelope<T> {
  data: { data: T[] };
}

const ALL = { per_page: 500 };

export async function listDirectorates(): Promise<Directorate[]> {
  const { data } = await apiClient.get<PaginatorEnvelope<Directorate>>('/directorates', { params: ALL });
  return data.data.data;
}

export async function listJobRoles(directorateId: number): Promise<JobRole[]> {
  const { data } = await apiClient.get<PaginatorEnvelope<JobRole>>(
    `/directorates/${directorateId}/roles`,
    { params: ALL },
  );
  return data.data.data;
}

export async function listSubjects(jobRoleId: number): Promise<Subject[]> {
  const { data } = await apiClient.get<PaginatorEnvelope<Subject>>('/subjects', {
    params: { ...ALL, job_role_id: jobRoleId },
  });
  return data.data.data;
}

export async function createSubject(jobRoleId: number, name: string): Promise<void> {
  await apiClient.post('/subjects', { job_role_id: jobRoleId, name });
}

export async function deleteSubject(id: number): Promise<void> {
  await apiClient.delete(`/subjects/${id}`);
}
