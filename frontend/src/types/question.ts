import type { User } from './user';

/**
 * Question bank domain types, used by admin/reviewer-facing pages.
 *
 * `Question` / `QuestionVersion` include `correct_answer` and `explanation`:
 * only a question's author and their directorate's superadmins can load them.
 */

export type QuestionType = 'mcq' | 'true_false' | 'essay';

// 'archived' exists in the backend enum (migrations 000008) and is used by
// the admin pipeline page; lists simply never returned it before.
export type QuestionStatus = 'draft' | 'pending' | 'approved' | 'rejected' | 'archived';

export type DifficultyLevel = 'easy' | 'medium' | 'hard';

/** A subject area within one job role: Directorate -> Job role -> Subject -> Question. */
export interface Subject {
  id: number;
  name: string;
  job_role_id: number;
  created_at: string;
  updated_at: string;
}

export interface QuestionOption {
  key: string;
  text: string;
}

export interface QuestionVersion {
  id: number;
  question_id: number;
  version_number: number;
  question_text: string;
  question_type: QuestionType;
  options: QuestionOption[] | null;
  correct_answer: string;
  marks: number;
  difficulty: DifficultyLevel;
  explanation: string | null;
  created_by: number;
  created_at: string;
}

export interface Question {
  id: number;
  directorate_id: number;
  job_role_id: number;
  job_role?: { id: number; name: string } | null;
  subject_id: number;
  subject?: Pick<Subject, 'id' | 'name'> | null;
  created_by: number;
  author?: User | null;
  status: QuestionStatus;
  current_version?: QuestionVersion | null;

  question_text?: string | null;
  question_type?: QuestionType | null;
  options?: QuestionOption[] | null;
  correct_answer?: string | null;
  marks?: number | null;
  difficulty?: DifficultyLevel | null;
  explanation?: string | null;

  submitted_at: string | null;
  approved_at: string | null;
  rejected_at: string | null;
  created_at: string;
  updated_at: string;
}

export interface Approval {
  id: number;
  question_id: number;
  question?: Question;
  reviewer_id: number;
  reviewer?: User;
  decision: 'approved' | 'rejected';
  comment: string | null;
  created_at: string;
}

/** One question in a drawn set, frozen at the version that was current when drawn. */
export interface GeneratedSetQuestion {
  question_id: number;
  question_version_id: number;
  position: number;
  subject: string | null;
  question_text: string;
  question_type: QuestionType;
  options: QuestionOption[] | null;
  correct_answer: string | null;
  explanation: string | null;
  marks: number;
  difficulty: DifficultyLevel;
}

/** A random set of approved questions drawn by a superadmin (GeneratedSetResource). */
export interface GeneratedSet {
  id: number;
  directorate_id: number;
  job_role_id: number;
  job_role?: { id: number; name: string } | null;
  generated_by: number;
  generator?: { id: number; name: string } | null;
  question_count: number;
  generated_at: string;
  created_at: string;
  /** Only on a single set (show / generate), not on the list. */
  questions?: GeneratedSetQuestion[];
}

export type QuestionWithVersion = Question & { current_version: QuestionVersion };

export interface QuestionFormInput {
  directorate_id: number;
  job_role_id: number;
  subject_id: number;
  question_text: string;
  question_type: QuestionType;
  options: QuestionOption[];
  correct_answer: string;
  explanation?: string;
  marks: number;
  difficulty: DifficultyLevel;
}
