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

export type EmailStatus = 'not_sent' | 'queued' | 'sent' | 'failed';

/** A candidate on a quiz's list. */
export interface QuizCandidate {
  id: number;
  candidate: { id: number; name: string; email: string; phone: string | null; staff_id: string | null };
  email_status: EmailStatus;
  email_error: string | null;
  email_sent_at: string | null;
  started?: boolean;
  created_at: string;
}

/** One row as read from an uploaded list (nothing saved yet). */
export interface CandidateRow {
  row: number;
  name: string;
  email: string;
  phone: string | null;
  staff_id: string | null;
  /** Empty when the row is ready to add. */
  errors: string[];
  /** Already known from an earlier quiz: their record is reused. */
  known: boolean;
}

export interface CandidatePreview {
  candidates: CandidateRow[];
  summary: { total: number; ready: number; with_problems: number };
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
