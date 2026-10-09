import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import {
  deleteQuestion,
  listQuestions,
  submitQuestionForReview,
  type ListQuestionsParams,
} from '@/api/questions';

export function useQuestionsList(params: ListQuestionsParams) {
  return useQuery({
    queryKey: ['questions', params],
    queryFn: () => listQuestions(params),
  });
}

export function useSubmitQuestionForReview() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (id: number) => submitQuestionForReview(id),
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: ['questions'] });
    },
  });
}

export function useDeleteQuestion() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (id: number) => deleteQuestion(id),
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: ['questions'] });
    },
  });
}
