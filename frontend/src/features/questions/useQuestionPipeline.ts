import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import {
  archiveQuestion,
  getQuestionPipeline,
  restoreQuestion,
  listQuestions,
  type ListQuestionsParams,
} from '@/api/questions';

/** One request feeds the whole admin pipeline board. */
export function useQuestionPipeline() {
  return useQuery({
    queryKey: ['questions', 'pipeline'],
    queryFn: getQuestionPipeline,
  });
}

/**
 * Filtered listing used by the pipeline page's stage browser. Archived
 * questions live behind the `archived` status param.
 */
export function useQuestionsByStatus(params: ListQuestionsParams) {
  return useQuery({
    queryKey: ['questions', 'stage', params],
    queryFn: () => listQuestions(params),
    placeholderData: keepPreviousData,
  });
}

export function useArchiveQuestion() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (id: number) => archiveQuestion(id),
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: ['questions'] });
      void queryClient.invalidateQueries({ queryKey: ['question-bank'] });
    },
  });
}

export function useRestoreQuestion() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (id: number) => restoreQuestion(id),
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: ['questions'] });
      void queryClient.invalidateQueries({ queryKey: ['question-bank'] });
    },
  });
}
