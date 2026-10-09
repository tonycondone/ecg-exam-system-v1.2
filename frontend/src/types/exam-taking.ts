/**
 * Candidate-facing exam-taking types.
 *
 * SECURITY: These types intentionally do NOT include `correct_answer` or
 * `explanation`. The backend contract guarantees it never sends those
 * fields to candidates while an attempt is in progress, and the frontend
 * must not assume/guess/display them either. ExamTakingPage must only ever
 * import `CandidateExamQuestion`, never `Question`/`QuestionVersion` from
 * `types/question.ts`.
 */

import type { QuestionType, QuestionOption, DifficultyLevel } from './question';

export interface CandidateExamQuestion {
  id: number;
  question_text: string;
  question_type: QuestionType;
  options: QuestionOption[] | null;
  marks: number;
  difficulty: DifficultyLevel;
  order: number;
}

export interface CandidateAnswerInput {
  question_id: number;
  answer: string;
}
