import apiClient, { ensureCsrfCookie } from './client';
import type { ApiSuccessResponse, CandidateAttempt, CandidateResult, CandidateReview, CandidateSession } from '@/types';

/** Quiz candidates: sign in with email + emailed access code (cookie session). */
export async function candidateSignIn(email: string, code: string): Promise<CandidateSession> {
  await ensureCsrfCookie();
  const { data } = await apiClient.post<ApiSuccessResponse<CandidateSession>>('/candidate/sign-in', { email, code });
  return data.data;
}

/** The signed-in candidate's quiz; 401 when signed out or signed in elsewhere. */
export async function getCandidateSession(): Promise<CandidateSession> {
  const { data } = await apiClient.get<ApiSuccessResponse<CandidateSession>>('/candidate/session');
  return data.data;
}

export async function candidateSignOut(): Promise<void> {
  await apiClient.post('/candidate/sign-out');
}

/** Start the quiz (the clock starts now), or resume it if already started. */
export async function startAttempt(): Promise<CandidateAttempt> {
  const { data } = await apiClient.post<ApiSuccessResponse<CandidateAttempt>>('/candidate/attempt');
  return data.data;
}

export async function getAttempt(): Promise<CandidateAttempt> {
  const { data } = await apiClient.get<ApiSuccessResponse<CandidateAttempt>>('/candidate/attempt');
  return data.data;
}

/** Hand in the quiz; it is marked at once. Submitting again returns the same result. */
export async function submitAttempt(): Promise<CandidateResult> {
  const { data } = await apiClient.post<ApiSuccessResponse<CandidateResult>>('/candidate/attempt/submit');
  return data.data;
}

/** The deadline as it stands now (a moderator may have added time). */
export async function getClock(): Promise<{ deadline_at: string; submitted_at: string | null; server_now: string }> {
  const { data } = await apiClient.get<ApiSuccessResponse<{ deadline_at: string; submitted_at: string | null; server_now: string }>>(
    '/candidate/attempt/clock',
  );
  return data.data;
}

/** After submitting: the questions with the candidate's and the correct answers. */
export async function getReview(): Promise<CandidateReview> {
  const { data } = await apiClient.get<ApiSuccessResponse<CandidateReview>>('/candidate/attempt/review');
  return data.data;
}

/** Save one answer (null clears it). changeNumber goes up with each change to that question. */
export async function saveAnswer(
  position: number,
  answer: string | null,
  changeNumber: number,
): Promise<{ position: number; answer: string | null; change_number: number; ignored: boolean }> {
  const { data } = await apiClient.put<
    ApiSuccessResponse<{ position: number; answer: string | null; change_number: number; ignored: boolean }>
  >(`/candidate/attempt/answers/${position}`, { answer, change_number: changeNumber });
  return data.data;
}
