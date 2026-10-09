import { useQuery } from '@tanstack/react-query';
import { useParams } from 'react-router-dom';
import { listCandidateExams, getAttemptResult } from '@/api/exams';
import { Spinner } from '@/components/Spinner';
import { Badge } from '@/components/Badge';
import { formatDateTime } from '@/utils/formatDate';

/**
 * Route is `/exams/:examId/results`. We resolve the candidate's own
 * attempt for that exam, then fetch its graded result.
 */
export function ExamResultsPage() {
  const { examId } = useParams<{ examId: string }>();

  const { data: myExams } = useQuery({
    queryKey: ['exams', 'mine'],
    queryFn: listCandidateExams,
  });

  const exam = myExams?.find((e) => e.id === Number(examId));

  const attemptId = exam?.attempt_id;

  const { data: result, isLoading } = useQuery({
    queryKey: ['attempts', 'result', attemptId],
    queryFn: () => getAttemptResult(Number(attemptId)),
    enabled: Boolean(attemptId),
  });

  if (isLoading || !myExams) {
    return <Spinner label="Loading your result…" />;
  }

  if (!result) {
    return (
      <div className="rounded-md bg-yellow-50 p-4 text-sm text-yellow-800">
        Your result is not yet available. Grading may still be in progress — please check back
        shortly.
      </div>
    );
  }

  return (
    <div className="mx-auto max-w-lg">
      <h1 className="mb-1 text-2xl font-bold text-gray-900">
        {exam?.title ?? result.exam_title ?? 'Exam result'}
      </h1>
      <p className="mb-6 text-sm text-gray-500">
        Graded {formatDateTime(result.graded_at ?? exam?.completed_at ?? '')}
      </p>

      <div className="rounded-lg border border-gray-200 bg-white p-6 text-center shadow-sm">
        <p className="text-sm text-gray-500">Your score</p>
        <p className="my-2 text-5xl font-bold text-gray-900">
          {result.marks_awarded ?? 0}/{result.total_marks ?? 0}
        </p>
        <p className="mb-4 text-lg text-gray-600">
          {(result.percentage ?? 0).toFixed(1)}%
        </p>
        <Badge tone={result.passed ? 'green' : 'red'}>
          {result.passed ? 'Pass' : 'Fail'}
        </Badge>
        <p className="mt-4 text-xs text-gray-400">
          Pass mark: {result.pass_mark_percentage ?? exam?.pass_mark_percentage ?? 0}%
        </p>
      </div>
    </div>
  );
}

export default ExamResultsPage;
