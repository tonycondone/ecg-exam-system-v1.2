import apiClient from './client';
import type { ApiSuccessResponse, UserRole } from '@/types';

/** A person as the IT admin console shows them in logs. */
export interface ConsolePerson {
  id: number;
  name: string;
  email: string;
  role: UserRole;
  directorate: string | null;
}

export interface ActivityEntry {
  id: number;
  action: string;
  description: string;
  subject: ConsolePerson | null;
  actor: ConsolePerson | null;
  created_at: string;
}

export interface SignInEntry {
  id: number;
  user: ConsolePerson | null;
  email: string | null;
  succeeded: boolean;
  result: string;
  ip_address: string | null;
  created_at: string;
}

export interface AdminDashboard {
  days: number;
  totals: { total: number; active: number; pending: number; locked: number };
  sign_ins: { signed_in: number; total: number; change_from_yesterday: number };
  series: { date: string; sign_ins: number; failed: number }[];
  setup: { finished: number; in_progress: number; not_started: number };
  locked_users: number[];
  recent_activity: ActivityEntry[];
}

export interface OrganisationJobRole {
  id: number;
  name: string;
  description: string | null;
  /** A count only: IT admins never receive question content. */
  questions_count: number;
  subjects: { id: number; name: string; questions_count: number }[];
}

export interface OrganisationDirectorate {
  id: number;
  name: string;
  code: string | null;
  description: string | null;
  users_count: number;
  superadmins_count: number;
  /** Active superadmins, names only. */
  superadmins: { id: number; name: string }[];
  job_roles: OrganisationJobRole[];
}

export interface ConsolePage<T> {
  data: T[];
  meta: { current_page: number; last_page: number; per_page: number; total: number };
}

/** The chart periods offered on the dashboard. */
export const RANGES = [
  { days: 7, label: '7D' },
  { days: 14, label: '2W' },
  { days: 30, label: '1M' },
  { days: 90, label: '3M' },
] as const;

export async function fetchAdminDashboard(days: number): Promise<AdminDashboard> {
  const { data } = await apiClient.get<ApiSuccessResponse<AdminDashboard>>('/admin/dashboard', {
    params: { days },
  });
  return data.data;
}

export async function fetchActivity(
  page: number,
  perPage: number,
  search?: string,
): Promise<ConsolePage<ActivityEntry>> {
  const { data } = await apiClient.get<ConsolePage<ActivityEntry>>('/admin/activity', {
    params: { page, per_page: perPage, search: search || undefined },
  });
  return data;
}

export async function fetchSignIns(
  page: number,
  perPage: number,
  failedOnly = false,
): Promise<ConsolePage<SignInEntry>> {
  const { data } = await apiClient.get<ConsolePage<SignInEntry>>('/admin/sign-ins', {
    params: { page, per_page: perPage, result: failedOnly ? 'failed' : undefined },
  });
  return data;
}

export async function fetchOrganisation(): Promise<OrganisationDirectorate[]> {
  const { data } =
    await apiClient.get<ApiSuccessResponse<OrganisationDirectorate[]>>('/admin/organisation');
  return data.data;
}

export async function addDirectorate(name: string, description?: string | null): Promise<void> {
  await apiClient.post('/directorates', { name, description: description || null });
}

export async function removeDirectorate(id: number): Promise<void> {
  await apiClient.delete(`/directorates/${id}`);
}

export async function addJobRole(
  directorateId: number,
  name: string,
  description?: string | null,
): Promise<{ id: number; name: string }> {
  const { data } = await apiClient.post<ApiSuccessResponse<{ id: number; name: string }>>(
    `/directorates/${directorateId}/roles`,
    { name, description: description || null },
  );
  return data.data;
}

export async function renameJobRole(
  directorateId: number,
  roleId: number,
  name: string,
): Promise<void> {
  await apiClient.put(`/directorates/${directorateId}/roles/${roleId}`, { name });
}

export async function updateJobRole(
  directorateId: number,
  roleId: number,
  values: { name: string; description: string | null },
): Promise<void> {
  await apiClient.put(`/directorates/${directorateId}/roles/${roleId}`, values);
}

export async function renameSubject(subjectId: number, name: string): Promise<void> {
  await apiClient.put(`/subjects/${subjectId}`, { name });
}

export async function updateDirectorate(
  id: number,
  values: { name: string; description: string | null },
): Promise<void> {
  await apiClient.put(`/directorates/${id}`, values);
}

export async function removeJobRole(directorateId: number, roleId: number): Promise<void> {
  await apiClient.delete(`/directorates/${directorateId}/roles/${roleId}`);
}
