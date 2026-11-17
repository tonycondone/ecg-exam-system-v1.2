/** scheduled: before it opens; open: candidates can sign in; closed: the window has passed. */
export type QuizStatus = 'scheduled' | 'open' | 'closed';

/** set: the same question set for everyone; random: a paper drawn for each candidate. */
export type QuestionMode = 'set' | 'random';

export type DrawCounts = { easy: number; medium: number; hard: number };

export interface Quiz {
  id: number;
  title: string;
  instructions: string | null;
  directorate_id: number;
  job_role_id: number;
  job_role?: { id: number; name: string } | null;
  /** Shown to invigilators, who see every directorate's quizzes. */
  directorate?: { id: number; name: string } | null;
  question_mode: QuestionMode;
  generated_set_id: number | null;
  question_set?: { id: number; question_count: number; generated_at: string } | null;
  draw_counts: DrawCounts | null;
  subject_id: number | null;
  subject?: { id: number; name: string } | null;
  /** Questions each candidate gets, in either mode. */
  question_count: number;
  opens_at: string;
  closes_at: string;
  duration_minutes: number;
  pass_mark_percent: number;
  /** Setup flag for the exam lab; browser checks are not enforced yet. */
  requires_safe_exam_browser: boolean;
  status: QuizStatus;
  candidates_count?: number;
  /** Candidates not yet sent a code, or whose email failed. */
  codes_to_send?: number;
  /** Code emails waiting to go out. */
  codes_sending?: number;
  results?: { started: number; submitted: number; passed: number; average_percent: number | null };
  /** A candidate has started: the paper, timing and pass mark are fixed. */
  started?: boolean;
  /** Exam lab: candidates blocked by wrong codes right now. */
  blocked_count?: number;
  /** Test-day notes written by the invigilator. */
  notes_count?: number;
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
  submitted?: boolean;
  /** Five wrong codes in a row: blocked until a new code. */
  blocked?: boolean;
  /** While they are sitting it. */
  live?: {
    answered: number | null;
    questions: number | null;
    deadline_at: string;
    last_seen_at: string | null;
    extra_minutes: number;
    reopened: boolean;
  } | null;
  result?: {
    score: number;
    max_score: number;
    percent: number;
    passed: boolean;
    started_at: string;
    submitted_at: string;
    submitted_via: 'candidate' | 'time_up';
    reopened?: boolean;
  } | null;
  /** The invigilator's test-day notes, oldest first. Candidates never see them. */
  notes?: QuizNote[];
  created_at: string;
}

export interface QuizNote {
  id: number;
  body: string;
  author: string | null;
  created_at: string;
}

/** The quiz list narrowed for the Exam lab and All quizzes. */
export type QuizListStatus = '' | 'open' | 'scheduled' | 'closed_today' | 'closed';

/** The invigilator's Exam lab: counts for the sidebar and anyone blocked by wrong codes. */
export interface ExamLabSummary {
  counts: { open: number; scheduled: number; closed_today: number; closed: number; all: number };
  blocked: { invitation_id: number; quiz_id: number; quiz_title: string; name: string }[];
  directorates: { id: number; name: string }[];
}

/** Everyone invited: Present once they started the quiz, otherwise Absent. */
export interface Attendance {
  summary: { invited: number; present: number; absent: number };
  candidates: {
    id: number;
    name: string;
    email: string;
    phone: string | null;
    staff_id: string | null;
    present: boolean;
    started_at: string | null;
  }[];
}

/** One sitting, for HR. */
export interface SessionReport {
  quiz: {
    id: number;
    title: string;
    directorate: string | null;
    opens_at: string;
    closes_at: string;
    duration_minutes: number;
    pass_mark_percent: number;
    status: QuizStatus;
  };
  invigilators: string[];
  attendance: { invited: number; present: number; absent: number };
  results: {
    submitted: number;
    passed: number;
    highest: number | null;
    average: number | null;
    lowest: number | null;
    time_ran_out: number;
  };
  actions: {
    extra_time_candidates: number;
    extra_time_minutes: number;
    extra_time_everyone: number;
    codes_shown: number;
    reopened: number;
    extended_minutes: number;
  };
  notes: { id: number; candidate: string; body: string; author: string | null; created_at: string }[];
}

export type ResultFilter = '' | 'submitted' | 'passed' | 'failed' | 'in_progress' | 'not_started';

/** After submitting: each question with the candidate's and the correct answer. */
export interface CandidateReview {
  result: CandidateResult;
  questions: {
    position: number;
    question_text: string;
    question_type: 'mcq' | 'true_false';
    options: { key: string; text: string }[];
    answer: string | null;
    correct_answer: string;
    is_correct: boolean;
    explanation: string | null;
  }[];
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
  result: CandidateResult | null;
}

/** A submitted quiz's mark, shown to the candidate. */
export interface CandidateResult {
  submitted_at: string;
  score: number;
  max_score: number;
  percent: number;
  passed: boolean;
  pass_mark_percent: number;
}

/** A candidate's quiz in progress: the questions (no correct answers) and their choices. */
export interface CandidateAttempt {
  quiz: { title: string; duration_minutes: number };
  attempt: { started_at: string; deadline_at: string; submitted_at: string | null; server_now: string };
  result: CandidateResult | null;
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
  question_mode: QuestionMode;
  generated_set_id: number | null;
  draw_counts: DrawCounts | null;
  subject_id: number | null;
  /** ISO 8601 */
  opens_at: string;
  closes_at: string;
  duration_minutes: number;
  pass_mark_percent: number;
  requires_safe_exam_browser: boolean;
}
