import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { createExam, listExams, getExamResults, publishExam } from '@/api/exams';
import type { ExamFormInput } from '@/api/exams';

export function useExamsList(params: { page?: number; per_page?: number } = {}) {
  return useQuery({
    queryKey: ['exams', 'list', params],
    queryFn: () => listExams(params),
  });
}

export function useCreateExam() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (payload: ExamFormInput) => createExam(payload),
    onSuccess: () => void queryClient.invalidateQueries({ queryKey: ['exams'] }),
  });
}

export function usePublishExam() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (id: number) => publishExam(id),
    onSuccess: () => void queryClient.invalidateQueries({ queryKey: ['exams'] }),
  });
}

/** Aggregated pass/fail + average-score summary for one exam. */
export function useExamResults(examId: number | null) {
  return useQuery({
    queryKey: ['exams', 'results', examId],
    queryFn: () => getExamResults(examId as number),
    enabled: examId !== null,
  });
}
