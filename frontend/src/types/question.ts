import type { User } from './user';

/**
 * Question bank domain types, used by admin/reviewer-facing pages.
 *
 * IMPORTANT: `Question` / `QuestionVersion` below include `correct_answer`
 * and `explanation`. These are ADMIN-ONLY shapes. The backend never sends
 * these fields to candidates during an exam attempt - see
 * `src/types/exam-taking.ts` for the narrower candidate-safe type used by
 * ExamTakingPage.
 */

export type QuestionType = 'mcq' | 'true_false' | 'essay';

// 'archived' exists in the backend enum (migrations 000008) and is used by
// the admin pipeline page; lists simply never returned it before.
export type QuestionStatus = 'draft' | 'pending' | 'approved' | 'rejected' | 'archived';

export type DifficultyLevel = 'easy' | 'medium' | 'hard';

export interface Subject {
  id: number;
  name: string;
  directorate_id: number;
  created_at: string;
  updated_at: string;
}

export interface Topic {
  id: number;
  name: string;
  subject_id: number;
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
  training_program_id: number;
  subject_id: number;
  subject?: Subject | null;
  topic_id: number;
  topic?: Topic | null;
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

export interface GeneratedSet {
  id: number;
  name: string;
  blueprint_id: number;
  question_ids: number[];
  created_at: string;
}

export type QuestionWithVersion = Question & { current_version: QuestionVersion };

export interface QuestionFormInput {
  directorate_id: number;
  job_role_id: number;
  training_program_id: number;
  subject_id: number;
  topic_id: number;
  question_text: string;
  question_type: QuestionType;
  options: QuestionOption[];
  correct_answer: string;
  explanation?: string;
  marks: number;
  difficulty: DifficultyLevel;
}
