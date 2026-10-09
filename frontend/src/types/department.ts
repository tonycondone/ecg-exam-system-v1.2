/** Department types. */
export type DepartmentStatus = 'active' | 'inactive';

export interface Department {
  id: number;
  directorate_id: number;
  name: string;
  code: string;
  description: string | null;
  status: DepartmentStatus;
  created_at: string;
  updated_at: string;
}
