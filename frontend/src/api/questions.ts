import apiClient from './client';
import type {
  ApiSuccessResponse,
  Approval,
  DifficultyLevel,
  GeneratedSet,
  PaginatedResponse,
  Question,
  QuestionFormInput,
  QuestionOption,
  QuestionStatus,
  QuestionType,
} from '@/types';

export interface ListQuestionsParams {
  status?: QuestionStatus;
  job_role_id?: number;
  subject_id?: number;
  difficulty?: DifficultyLevel;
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

/** One question as read from an uploaded Word document (nothing saved yet). */
export interface ImportedQuestion {
  number: number;
  question_text: string;
  question_type: QuestionType;
  options: QuestionOption[];
  /** The option key, or "true"/"false"; null when none was found. */
  correct_answer: string | null;
  difficulty: DifficultyLevel;
  explanation: string | null;
  /** Empty when the question is ready to send. */
  errors: string[];
}

export interface ImportPreview {
  questions: ImportedQuestion[];
  summary: { total: number; ready: number; with_problems: number };
}

export interface ImportPlacement {
  job_role_id: number;
  subject_id: number;
}

/** Read a Word document and show what was understood. Saves nothing. */
export async function previewQuestionImport(
  placement: ImportPlacement & { difficulty: DifficultyLevel },
  file: File,
): Promise<ImportPreview> {
  const form = new FormData();
  form.append('job_role_id', String(placement.job_role_id));
  form.append('subject_id', String(placement.subject_id));
  form.append('difficulty', placement.difficulty);
  form.append('file', file);
  const { data } = await apiClient.post<ApiSuccessResponse<ImportPreview>>('/questions/import/preview', form);
  return data.data;
}

/** Save the confirmed questions; each goes straight to Pending review. */
export async function importQuestions(
  placement: ImportPlacement & { file_name: string },
  questions: ImportedQuestion[],
): Promise<{ created: number; message: string }> {
  const { data } = await apiClient.post<ApiSuccessResponse<{ created: number }>>('/questions/import', {
    ...placement,
    questions: questions.map(({ question_text, question_type, options, correct_answer, difficulty, explanation }) => ({
      question_text,
      question_type,
      options,
      correct_answer,
      difficulty,
      explanation,
    })),
  });
  return { created: data.data.created, message: data.message };
}

/** Save a downloaded file, using the server's file name when it gives one. */
async function saveDownload(path: string, fallbackName: string): Promise<void> {
  const response = await apiClient.get<Blob>(path, { responseType: 'blob' });
  const disposition = String(response.headers['content-disposition'] ?? '');
  const name = /filename="?([^";]+)"?/i.exec(disposition)?.[1] ?? fallbackName;

  const url = URL.createObjectURL(response.data);
  const link = document.createElement('a');
  link.href = url;
  link.download = name;
  document.body.appendChild(link);
  link.click();
  link.remove();
  URL.revokeObjectURL(url);
}

/** The sample Word document, saved to the user's computer. */
export function downloadImportTemplate(): Promise<void> {
  return saveDownload('/questions/import/template', 'question-upload-sample.docx');
}

/** A drawn set as a Word document: the question paper, then the answer key on its own page. */
export function downloadQuestionSet(id: number): Promise<void> {
  return saveDownload(`/question-sets/${id}/export`, `question-set-${id}.docx`);
}

/** How many questions of each difficulty, e.g. 30 easy, 15 medium, 5 hard. */
export type DifficultyCounts = Record<DifficultyLevel, number>;

export interface DrawQuestionSetInput {
  job_role_id: number;
  /** Optional: only draw from one subject of the job role. */
  subject_id?: number | null;
  counts: DifficultyCounts;
}

/** Approved questions of each difficulty a job role (or one subject) has. */
export async function getAvailableForSet(jobRoleId: number, subjectId?: number | null): Promise<DifficultyCounts> {
  const { data } = await apiClient.get<ApiSuccessResponse<DifficultyCounts>>('/question-sets/available', {
    params: { job_role_id: jobRoleId, subject_id: subjectId ?? undefined },
  });
  return data.data;
}

/**
 * Superadmins: draw N approved questions at random for a job role in their
 * directorate. Backend route: POST /question-sets/generate (422 with a
 * message when the bank holds fewer approved questions than asked for).
 */
export async function drawQuestionSet(payload: DrawQuestionSetInput): Promise<GeneratedSet> {
  const { data } = await apiClient.post<ApiSuccessResponse<GeneratedSet>>(
    '/question-sets/generate',
    payload,
  );
  return data.data;
}

/** Sets drawn in the moderator's directorate, newest first (optionally one job role's). */
export async function listQuestionSets(
  params: { page?: number; per_page?: number; job_role_id?: number } = {},
): Promise<PaginatedResponse<GeneratedSet>> {
  const { data } = await apiClient.get<PaginatedResponse<GeneratedSet>>('/question-sets', { params });
  return data;
}

/** One set with its questions and answer key, as drawn. */
export async function getQuestionSet(id: number): Promise<GeneratedSet> {
  const { data } = await apiClient.get<ApiSuccessResponse<GeneratedSet>>(`/question-sets/${id}`);
  return data.data;
}
