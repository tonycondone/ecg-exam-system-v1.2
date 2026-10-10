import apiClient from './client';
import type {
  ApiSuccessResponse,
  Approval,
  GeneratedSet,
  PaginatedResponse,
  Question,
  QuestionFormInput,
  QuestionStatus,
} from '@/types';

export interface ListQuestionsParams {
  status?: QuestionStatus;
  subject_id?: number;
  topic_id?: number;
  search?: string;
  page?: number;
  per_page?: number;
}

export async function listQuestions(
  params: ListQuestionsParams = {},
): Promise<PaginatedResponse<Question>> {
  const { data } = await apiClient.get<PaginatedResponse<Question>>('/questions', { params });
  return data;
}

export async function getQuestion(id: number): Promise<Question> {
  const { data } = await apiClient.get<ApiSuccessResponse<Question>>(`/questions/${id}`);
  return data.data;
}

export async function createQuestion(payload: QuestionFormInput): Promise<Question> {
  const { data } = await apiClient.post<ApiSuccessResponse<Question>>('/questions', payload);
  return data.data;
}

export async function updateQuestion(
  id: number,
  payload: Partial<QuestionFormInput>,
): Promise<Question> {
  const { data } = await apiClient.put<ApiSuccessResponse<Question>>(`/questions/${id}`, payload);
  return data.data;
}

export async function deleteQuestion(id: number): Promise<void> {
  await apiClient.delete(`/questions/${id}`);
}

export async function submitQuestionForReview(id: number): Promise<Question> {
  const { data } = await apiClient.post<ApiSuccessResponse<Question>>(`/questions/${id}/submit`);
  return data.data;
}

export async function approveQuestion(id: number): Promise<Approval> {
  const { data } = await apiClient.post<ApiSuccessResponse<Approval>>(`/questions/${id}/approve`);
  return data.data;
}

export async function rejectQuestion(id: number, comment: string): Promise<Approval> {
  const { data } = await apiClient.post<ApiSuccessResponse<Approval>>(`/questions/${id}/reject`, {
    comment,
  });
  return data.data;
}

export interface QuestionPipelinePayload {
  counts: {
    draft: number;
    pending: number;
    approved: number;
    rejected: number;
    archived: number;
  };
  total: number;
  samples: {
    draft: PipelineSample[];
    pending: PipelineSample[];
    rejected: PipelineSample[];
  };
}

export interface PipelineSample {
  id: number;
  question_text: string | null;
  difficulty: string | null;
  subject: string | null;
  author: string | null;
  updated_at: string | null;
}

/** Backend route: GET /questions/pipeline (QuestionController@pipeline).
 * One request feeds the whole admin pipeline board. */
export async function getQuestionPipeline(): Promise<QuestionPipelinePayload> {
  const { data } = await apiClient.get<ApiSuccessResponse<QuestionPipelinePayload>>(
    '/questions/pipeline',
  );
  return data.data;
}

/** Admin lifecycle control: pull a question out of the active pool. */
export async function archiveQuestion(id: number): Promise<Question> {
  const { data } = await apiClient.post<ApiSuccessResponse<Question>>(`/questions/${id}/archive`);
  return data.data;
}

/** Admin lifecycle control: put an archived question back. */
export async function restoreQuestion(id: number): Promise<Question> {
  const { data } = await apiClient.post<ApiSuccessResponse<Question>>(`/questions/${id}/restore`);
  return data.data;
}

export async function listApprovalQueue(
  params: { page?: number; per_page?: number } = {},
): Promise<PaginatedResponse<Question>> {
  // Backend route: GET /questions/approval-queue (QuestionController::approvalQueue).
  // Already scoped server-side to the reviewer's directorate and to
  // status=pending - no client-side filtering needed.
  const { data } = await apiClient.get<PaginatedResponse<Question>>(
    '/questions/approval-queue',
    { params },
  );
  return data;
}

/**
 * Ad-hoc generation of N approved questions for a job role (independent of
 * any exam blueprint). Backend route: POST /question-sets/generate, which
 * expects `{ job_role_id, count }` (see GenerateQuestionSetRequest) - not
 * a blueprint ID.
 */
export async function generateQuestionSet(
  jobRoleId: number,
  count: number,
): Promise<GeneratedSet> {
  const { data } = await apiClient.post<ApiSuccessResponse<GeneratedSet>>(
    '/question-sets/generate',
    { job_role_id: jobRoleId, count },
  );
  return data.data;
}
