/**
 * User, role, and organisational structure types.
 */

export type UserRole = 'it-admin' | 'admin' | 'superadmin' | 'candidate';

export type UserStatus = 'active' | 'inactive';

export interface Directorate {
  id: number;
  name: string;
  code: string | null;
  description: string | null;
  status: UserStatus;
  created_at: string;
  updated_at: string;
}

export interface JobRole {
  id: number;
  name: string;
  directorate_id: number;
  created_at: string;
  updated_at: string;
}

export interface TrainingProgram {
  id: number;
  name: string;
  description: string | null;
  directorate_id: number;
  created_at: string;
  updated_at: string;
}

export interface User {
  id: number;
  name: string;
  email: string;
  role: UserRole;
  status: UserStatus;
  directorate_id: number | null;
  job_role_id: number | null;
  training_program_id: number | null;
  directorate?: Directorate | null;
  created_at: string;
  updated_at: string;
}
