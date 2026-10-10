import type { CandidateExamQuestion } from './exam-taking';
import type { DifficultyLevel } from './question';

/**
 * Exam blueprint, exam, and attempt types.
 *
 * These field names intentionally mirror the backend resources exactly
 * (ExamResource, ExamAttemptResource, ExamBlueprint model) rather than
 * using frontend-only aliases - see backend/app/Http/Resources for the
 * source of truth.
 */

export type ExamStatus = 'draft' | 'published' | 'closed';

export type AttemptStatus = 'in_progress' | 'submitted' | 'graded';

export type AttemptResult = 'pass' | 'fail';

/** One row of the exam-blueprint builder UI: N questions of a given
 * difficulty from a given subject. Multiple rows for the same subject
 * (different difficulties) are merged into `config.subjects`/
 * `config.difficulty` when submitted - see api/exams.ts. */
export interface BlueprintDistributionRow {
  subject_id: number;
  difficulty: DifficultyLevel;
  count: number;
}

export interface ExamBlueprint {
  id: number;
  name: string;
  directorate_id: number;
  exam_id: number | null;
  total_questions: number;
  config: {
    subjects?: { subject_id: number; count: number }[];
    difficulty?: Partial<Record<DifficultyLevel, number>>;
  };
  created_at: string;
  updated_at: string;
}

export interface BlueprintValidationResult {
  sufficient: boolean;
  valid: boolean;
  shortfalls: Array<
    | { subject_id: number; required: number; requested?: number; available: number; shortfall: number }
    | { difficulty: DifficultyLevel; required: number; requested?: number; available: number; shortfall: number }
    | { scope: 'total'; required: number; requested?: number; available: number; shortfall: number }
  >;
}

export interface Exam {
  id: number;
  directorate_id: number;
  job_role_id: number;
  training_program_id: number;
  cohort_id: number | null;
  name: string;
  title: string;
  duration_minutes: number;
  pass_mark: number;
  pass_mark_percentage: number;
  status: ExamStatus;
  scheduled_at: string | null;
  starts_at: string | null;
  ends_at: string | null;
  created_by: number;
  question_count?: number;
  total_marks?: number | null;
  attempt_id?: number | null;
  attempt_status?: AttemptStatus | null;
  started_at?: string | null;
  completed_at?: string | null;
  submitted_at?: string | null;
  marks_awarded?: number | null;
  percentage?: number | null;
  result?: AttemptResult | null;
  created_at: string;
  updated_at: string;
}

export interface ExamSummary extends Exam {
  question_count: number;
}

export interface AttemptAnswer {
  id: number;
  question_id: number;
  /** NULL until the candidate saves an answer (backend stores nullable). */
  answer: string | null;
  is_correct: boolean | null;
  marks_awarded: number | null;
}

export interface ExamAttempt {
  id: number;
  exam_id: number;
  user_id: number;
  status: AttemptStatus;
  started_at: string;
  submitted_at: string | null;
  expires_at: string | null;
  score: number | null;
  percentage: number | null;
  result: AttemptResult | null;
  created_at: string;
}

export interface ExamAttemptWithQuestions extends ExamAttempt {
  questions: CandidateExamQuestion[];
  /**
   * Stored answers from a previous save (start/resume contract of
   * AttemptController@show + start). While the attempt is open the
   * backend nulls is_correct/marks_awarded so candidates cannot probe.
   */
  answers: AttemptAnswer[];
}

/** Shape returned by GET /attempts/{id}/result (ExamAttemptResource). */
export interface ExamResult extends ExamAttempt {
  answers: AttemptAnswer[];
  exam_title?: string | null;
  graded_at?: string | null;
  marks_awarded?: number | null;
  total_marks?: number | null;
  passed?: boolean | null;
  pass_mark_percentage?: number | null;
}
