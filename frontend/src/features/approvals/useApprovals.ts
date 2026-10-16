import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { approveQuestion, listApprovalQueue, rejectQuestion } from '@/api/questions';

export function useApprovalQueue(page: number, perPage: number) {
  return useQuery({
    queryKey: ['approvals', 'queue', page, perPage],
    queryFn: () => listApprovalQueue({ page, per_page: perPage }),
    placeholderData: keepPreviousData,
  });
}

/** A decision changes the queue, the pipeline counts and the bank. */
function useRefreshAfterReview() {
  const queryClient = useQueryClient();
  return () => {
    void queryClient.invalidateQueries({ queryKey: ['approvals'] });
    void queryClient.invalidateQueries({ queryKey: ['questions'] });
    void queryClient.invalidateQueries({ queryKey: ['question-bank'] });
  };
}

export function useApproveQuestion() {
  const refresh = useRefreshAfterReview();
  return useMutation({
    mutationFn: (id: number) => approveQuestion(id),
    onSuccess: refresh,
  });
}

export function useRejectQuestion() {
  const refresh = useRefreshAfterReview();
  return useMutation({
    mutationFn: ({ id, comment }: { id: number; comment: string }) => rejectQuestion(id, comment),
    onSuccess: refresh,
  });
}
