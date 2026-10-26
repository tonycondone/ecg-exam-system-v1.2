/** scheduled: before it opens; open: candidates can sign in; closed: the window has passed. */
export type QuizStatus = 'scheduled' | 'open' | 'closed';

export interface Quiz {
  id: number;
  title: string;
  instructions: string | null;
  directorate_id: number;
  job_role_id: number;
  job_role?: { id: number; name: string } | null;
  generated_set_id: number;
  question_set?: { id: number; question_count: number; generated_at: string } | null;
  opens_at: string;
  closes_at: string;
  duration_minutes: number;
  pass_mark_percent: number;
  status: QuizStatus;
  candidates_count?: number;
  /** A candidate has started: the paper, timing and pass mark are fixed. */
  started?: boolean;
  creator?: { id: number; name: string } | null;
  created_at: string;
  updated_at: string;
}

export interface QuizFormInput {
  title: string;
  instructions: string | null;
  job_role_id: number;
  generated_set_id: number;
  /** ISO 8601 */
  opens_at: string;
  closes_at: string;
  duration_minutes: number;
  pass_mark_percent: number;
}
