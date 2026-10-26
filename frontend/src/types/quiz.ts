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
  /** Candidates not yet sent a code, or whose email failed. */
  codes_to_send?: number;
  /** Code emails waiting to go out. */
  codes_sending?: number;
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

/** What a signed-in candidate sees about their quiz (no questions). */
export interface CandidateSession {
  candidate: { name: string; email: string };
  quiz: {
    title: string;
    job_role: string | null;
    instructions: string | null;
    opens_at: string;
    closes_at: string;
    duration_minutes: number;
    question_count: number | null;
    pass_mark_percent: number;
    status: QuizStatus;
  };
  attempt: { state: 'not_started' | 'in_progress' | 'submitted'; deadline_at: string | null };
}

/** A candidate's quiz in progress: the questions (no correct answers) and their choices. */
export interface CandidateAttempt {
  quiz: { title: string; duration_minutes: number };
  attempt: { started_at: string; deadline_at: string; submitted_at: string | null; server_now: string };
  questions: {
    position: number;
    question_text: string;
    question_type: 'mcq' | 'true_false';
    options: { key: string; text: string }[];
    answer: string | null;
    change_number: number;
  }[];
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
