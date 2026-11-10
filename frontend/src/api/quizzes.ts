import apiClient from './client';
import { saveDownload } from './download';
import type {
  ApiSuccessResponse,
  Attendance,
  ExamLabSummary,
  CandidatePreview,
  CandidateRow,
  PaginatedResponse,
  Quiz,
  QuizCandidate,
  QuizFormInput,
  QuizListStatus,
  QuizNote,
  ResultFilter,
  SessionReport,
} from '@/types';

/**
 * Moderators: their directorate's quizzes; invigilators: every quiz. Narrowed by
 * status (open quizzes by closing time, upcoming by opening time, closed latest
 * first), directorate (invigilators), part of the title, or closed within N days.
 */
export async function listQuizzes(
  params: {
    page?: number;
    per_page?: number;
    status?: QuizListStatus;
    directorate_id?: number;
    search?: string;
    closed_days?: number;
  } = {},
): Promise<PaginatedResponse<Quiz>> {
  const { data } = await apiClient.get<PaginatedResponse<Quiz>>('/quizzes', { params });
  return data;
}

export async function getQuiz(id: number): Promise<Quiz> {
  const { data } = await apiClient.get<ApiSuccessResponse<Quiz>>(`/quizzes/${id}`);
  return data.data;
}

export async function createQuiz(payload: QuizFormInput): Promise<Quiz> {
  const { data } = await apiClient.post<ApiSuccessResponse<Quiz>>('/quizzes', payload);
  return data.data;
}

export async function updateQuiz(id: number, payload: QuizFormInput): Promise<Quiz> {
  const { data } = await apiClient.put<ApiSuccessResponse<Quiz>>(`/quizzes/${id}`, payload);
  return data.data;
}

/** Refused (422) once a candidate has started. */
export async function deleteQuiz(id: number): Promise<void> {
  await apiClient.delete(`/quizzes/${id}`);
}

/** A quiz's candidates with their results, by name; search matches name, email or staff ID. */
export async function listQuizCandidates(
  quizId: number,
  params: { page?: number; per_page?: number; search?: string; result?: ResultFilter; sort?: 'time_left' } = {},
): Promise<PaginatedResponse<QuizCandidate>> {
  const { data } = await apiClient.get<PaginatedResponse<QuizCandidate>>(`/quizzes/${quizId}/candidates`, { params });
  return data;
}

/** Every candidate with their mark, as an Excel workbook. */
export function downloadResults(quizId: number): Promise<void> {
  return saveDownload(`/quizzes/${quizId}/results/export`, 'quiz-results.xlsx');
}

/** The empty Excel list with the headings. */
export function downloadCandidateTemplate(quizId: number): Promise<void> {
  return saveDownload(`/quizzes/${quizId}/candidates/template`, 'candidates-template.xlsx');
}

/** Read an Excel (.xlsx) or .csv list and show what was understood. Saves nothing. */
export async function previewCandidates(quizId: number, file: File): Promise<CandidatePreview> {
  const form = new FormData();
  form.append('file', file);
  const { data } = await apiClient.post<ApiSuccessResponse<CandidatePreview>>(`/quizzes/${quizId}/candidates/preview`, form);
  return data.data;
}

/** Add the confirmed rows to the quiz. */
export async function addCandidates(
  quizId: number,
  rows: CandidateRow[],
  fileName: string,
): Promise<{ added: number; message: string }> {
  const { data } = await apiClient.post<ApiSuccessResponse<{ added: number }>>(`/quizzes/${quizId}/candidates`, {
    file_name: fileName,
    candidates: rows.map(({ row, name, email, phone, staff_id }) => ({ row, name, email, phone, staff_id })),
  });
  return { added: data.data.added, message: data.message };
}

/** Email a code to everyone not yet sent one (or whose email failed). */
export async function sendCodes(quizId: number): Promise<{ queued: number; message: string }> {
  const { data } = await apiClient.post<ApiSuccessResponse<{ queued: number }>>(`/quizzes/${quizId}/candidates/send-codes`);
  return { queued: data.data.queued, message: data.message };
}

/** A new code for one candidate; their old one stops working once it has gone. */
export async function resendCode(quizId: number, invitationId: number): Promise<string> {
  const { data } = await apiClient.post<ApiSuccessResponse<null>>(`/quizzes/${quizId}/candidates/${invitationId}/resend`);
  return data.message;
}

/** Test day: more minutes for a candidate who is sitting the quiz. */
export async function giveExtraTime(quizId: number, invitationId: number, minutes: number): Promise<string> {
  const { data } = await apiClient.post<ApiSuccessResponse<null>>(`/quizzes/${quizId}/candidates/${invitationId}/extra-time`, { minutes });
  return data.message;
}

/** Test day: more minutes for everyone sitting the quiz now (started, not submitted). */
export async function giveExtraTimeToAll(quizId: number, minutes: number): Promise<string> {
  const { data } = await apiClient.post<ApiSuccessResponse<{ candidates: number }>>(`/quizzes/${quizId}/extra-time`, { minutes });
  return data.message;
}

/** Test day: undo a submission; the candidate carries on for `minutes` with their saved answers. */
export async function reopenAttempt(quizId: number, invitationId: number, minutes: number): Promise<string> {
  const { data } = await apiClient.post<ApiSuccessResponse<null>>(`/quizzes/${quizId}/candidates/${invitationId}/reopen`, { minutes });
  return data.message;
}

/** Test day: a new code to read out (shown once; the old code stops working). */
export async function showNewCode(quizId: number, invitationId: number): Promise<string> {
  const { data } = await apiClient.post<ApiSuccessResponse<{ code: string }>>(`/quizzes/${quizId}/candidates/${invitationId}/show-code`);
  return data.data.code;
}

/** Test day: close the quiz `minutes` later. */
export async function extendQuiz(quizId: number, minutes: number): Promise<string> {
  const { data } = await apiClient.post<ApiSuccessResponse<{ closes_at: string }>>(`/quizzes/${quizId}/extend`, { minutes });
  return data.message;
}

/** Refused (422) once the candidate has started or the quiz has closed. */
export async function removeCandidate(quizId: number, invitationId: number): Promise<void> {
  await apiClient.delete(`/quizzes/${quizId}/candidates/${invitationId}`);
}

/** Invigilators: Exam lab counts, anyone blocked by wrong codes, and the directorates to filter by. */
export async function getExamLab(): Promise<ExamLabSummary> {
  const { data } = await apiClient.get<ApiSuccessResponse<ExamLabSummary>>('/exam-lab');
  return data.data;
}

/** Test day: a note about one candidate, for the session report. Candidates never see it. */
export async function addNote(quizId: number, invitationId: number, body: string): Promise<QuizNote> {
  const { data } = await apiClient.post<ApiSuccessResponse<QuizNote>>(`/quizzes/${quizId}/candidates/${invitationId}/notes`, { body });
  return data.data;
}

/** Everyone invited, Present (started the quiz) or Absent. */
export async function getAttendance(quizId: number): Promise<Attendance> {
  const { data } = await apiClient.get<ApiSuccessResponse<Attendance>>(`/quizzes/${quizId}/attendance`);
  return data.data;
}

/** The attendance list as an Excel workbook. */
export function downloadAttendance(quizId: number): Promise<void> {
  return saveDownload(`/quizzes/${quizId}/attendance/export`, 'attendance.xlsx');
}

/** One sitting for HR: attendance, results, what the invigilator did and their notes. */
export async function getSessionReport(quizId: number): Promise<SessionReport> {
  const { data } = await apiClient.get<ApiSuccessResponse<SessionReport>>(`/quizzes/${quizId}/report`);
  return data.data;
}
