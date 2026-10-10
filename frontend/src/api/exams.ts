import apiClient from './client';
import type {
  ApiSuccessResponse,
  AttemptAnswer,
  BlueprintDistributionRow,
  BlueprintValidationResult,
  Exam,
  ExamAttempt,
  ExamAttemptWithQuestions,
  ExamBlueprint,
  ExamResult,
  ExamSummary,
  PaginatedResponse,
} from '@/types';

export interface BlueprintFormInput {
  name: string;
  total_questions: number;
  distribution: BlueprintDistributionRow[];
  directorate_id: number;
}

export async function createExamBlueprint(payload: BlueprintFormInput): Promise<ExamBlueprint> {
  const { data } = await apiClient.post<ApiSuccessResponse<ExamBlueprint>>(
    '/exam-blueprints',
    payload,
  );
  return data.data;
}

export async function validateExamBlueprint(
  payload: BlueprintFormInput,
): Promise<BlueprintValidationResult> {
  const { data } = await apiClient.post<ApiSuccessResponse<BlueprintValidationResult>>(
    '/exam-blueprints/validate',
    payload,
  );
  return data.data;
}

export async function listExamBlueprints(): Promise<ExamBlueprint[]> {
  const { data } = await apiClient.get<ApiSuccessResponse<ExamBlueprint[]>>('/exam-blueprints');
  return data.data;
}

export async function generateExamFromBlueprint(blueprintId: number): Promise<ExamSummary> {
  const { data } = await apiClient.post<ApiSuccessResponse<ExamSummary>>(
    `/exam-blueprints/${blueprintId}/generate`,
  );
  return data.data;
}

/**
 * Matches the backend ExamController@store validation exactly:
 * training_program_id, name, duration_minutes, pass_mark, scheduled_at
 * (cohort_id is a schema placeholder with no table yet, so it is not
 * exposed here — see ExamController::mine's comment).
 */
export interface ExamFormInput {
  training_program_id: number;
  name: string;
  duration_minutes: number;
  pass_mark: number;
  scheduled_at?: string;
}

export async function createExam(payload: ExamFormInput): Promise<Exam> {
  const { data } = await apiClient.post<ApiSuccessResponse<Exam>>('/exams', payload);
  return data.data;
}

export async function publishExam(id: number): Promise<Exam> {
  const { data } = await apiClient.post<ApiSuccessResponse<Exam>>(`/exams/${id}/publish`);
  return data.data;
}

/**
 * Aggregate results shape returned by ExamController@results:
 * { exam: ExamResource, summary: {...}, attempts: [...] }.
 */
export interface ExamResultsPayload {
  exam: ExamSummary;
  summary: {
    total_attempts: number;
    passed: number;
    failed: number;
    average_score: number;
    average_percentage: number;
  };
  attempts: unknown[];
}

export async function getExamResults(id: number): Promise<ExamResultsPayload> {
  const { data } = await apiClient.get<ApiSuccessResponse<ExamResultsPayload>>(
    `/exams/${id}/results`,
  );
  return data.data;
}

export async function listCandidateExams(): Promise<ExamSummary[]> {
  const { data } = await apiClient.get<ApiSuccessResponse<ExamSummary[]>>('/exams/mine');
  return data.data;
}

export async function startAttempt(examId: number): Promise<ExamAttemptWithQuestions> {
  const { data } = await apiClient.post<ApiSuccessResponse<ExamAttemptWithQuestions>>(
    `/exams/${examId}/attempts/start`,
  );
  return data.data;
}

export async function getAttempt(attemptId: number): Promise<ExamAttemptWithQuestions> {
  const { data } = await apiClient.get<ApiSuccessResponse<ExamAttemptWithQuestions>>(
    `/attempts/${attemptId}`,
  );
  return data.data;
}

export async function saveAttemptAnswer(
  attemptId: number,
  questionId: number,
  answer: string,
): Promise<AttemptAnswer> {
  const { data } = await apiClient.post<ApiSuccessResponse<AttemptAnswer>>(
    `/attempts/${attemptId}/answers`,
    { question_id: questionId, answer },
  );
  return data.data;
}

export async function submitAttempt(attemptId: number): Promise<ExamAttempt> {
  const { data } = await apiClient.post<ApiSuccessResponse<ExamAttempt>>(
    `/attempts/${attemptId}/submit`,
  );
  return data.data;
}

export async function getAttemptResult(attemptId: number): Promise<ExamResult> {
  const { data } = await apiClient.get<ApiSuccessResponse<ExamResult>>(
    `/attempts/${attemptId}/result`,
  );
  return data.data;
}

export async function listExams(
  params: { page?: number; per_page?: number } = {},
): Promise<PaginatedResponse<ExamSummary>> {
  const { data } = await apiClient.get<PaginatedResponse<ExamSummary>>('/exams', { params });
  return data;
}
