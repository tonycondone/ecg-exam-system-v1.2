import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { getAttempt, saveAttemptAnswer, startAttempt, submitAttempt } from '@/api/exams';

export function useStartAttempt(examId: number) {
  return useQuery({
    queryKey: ['attempts', 'start', examId],
    queryFn: () => startAttempt(examId),
    staleTime: Infinity,
    retry: false,
  });
}

export function useAttempt(attemptId: number | null) {
  return useQuery({
    queryKey: ['attempts', attemptId],
    queryFn: () => getAttempt(attemptId as number),
    enabled: attemptId !== null,
  });
}

export function useSaveAnswer(attemptId: number) {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ questionId, answer }: { questionId: number; answer: string }) =>
      saveAttemptAnswer(attemptId, questionId, answer),
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: ['attempts', attemptId] });
    },
  });
}

export function useSubmitAttempt(attemptId: number) {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: () => submitAttempt(attemptId),
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: ['attempts', attemptId] });
    },
  });
}
