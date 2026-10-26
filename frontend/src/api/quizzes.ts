import apiClient from './client';
import type { ApiSuccessResponse, PaginatedResponse, Quiz, QuizFormInput } from '@/types';

/** Exam moderators: their directorate's quizzes, latest opening first. */
export async function listQuizzes(
  params: { page?: number; per_page?: number } = {},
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
