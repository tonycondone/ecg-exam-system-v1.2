import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { approveQuestion, listApprovalQueue, rejectQuestion } from '@/api/questions';

export function useApprovalQueue(page: number) {
  return useQuery({
    queryKey: ['approvals', 'queue', page],
    queryFn: () => listApprovalQueue({ page }),
  });
}

export function useApproveQuestion() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (id: number) => approveQuestion(id),
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: ['approvals'] });
      void queryClient.invalidateQueries({ queryKey: ['questions'] });
    },
  });
}

export function useRejectQuestion() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ id, comment }: { id: number; comment: string }) => rejectQuestion(id, comment),
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: ['approvals'] });
      void queryClient.invalidateQueries({ queryKey: ['questions'] });
    },
  });
}
