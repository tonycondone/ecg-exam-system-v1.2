import { useMutation, useQueryClient } from '@tanstack/react-query';
import { useNavigate } from 'react-router-dom';
import { candidateSignOut } from '@/api/candidate';

/**
 * Ends the candidate's session and goes back to the sign-in page, with a
 * line saying what happens next. Signing out never touches their answers.
 */
export function useCandidateSignOut(notice = 'You have signed out.') {
  const navigate = useNavigate();
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: candidateSignOut,
    // Signed out either way (if the session had already ended, the server says 401).
    onSettled: () => {
      queryClient.removeQueries({ queryKey: ['candidate-session'] });
      queryClient.removeQueries({ queryKey: ['candidate-attempt'] });
      queryClient.removeQueries({ queryKey: ['candidate-review'] });
      navigate('/quiz', { replace: true, state: { notice } });
    },
  });
}
