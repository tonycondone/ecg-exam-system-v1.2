import apiClient from './client';
import type { ApiSuccessResponse, TrainingProgram } from '@/types';

/** Backend route: GET /api/v1/programs (ProgramController@index, open to all authenticated users). */
export async function listTrainingPrograms(): Promise<TrainingProgram[]> {
  const { data } = await apiClient.get<ApiSuccessResponse<TrainingProgram[]>>('/programs');
  return data.data;
}

export interface ProgramFormInput {
  directorate_id: number;
  name: string;
  description?: string;
}

export async function createTrainingProgram(payload: ProgramFormInput): Promise<TrainingProgram> {
  const { data } = await apiClient.post<ApiSuccessResponse<TrainingProgram>>('/programs', payload);
  return data.data;
}
