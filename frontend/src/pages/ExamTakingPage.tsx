import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { useNavigate, useParams } from 'react-router-dom';
import { useStartAttempt, useSaveAnswer, useSubmitAttempt } from '@/features/exams/useExamAttempt';
import { useCountdown } from '@/features/exams/useCountdown';
import { debounce } from '@/utils/debounce';
import { formatCountdown } from '@/utils/formatDate';
import { Spinner } from '@/components/Spinner';
import { Button } from '@/components/Button';
import { Modal } from '@/components/Modal';
import { inputClassName } from '@/utils/ui';
import type { CandidateExamQuestion } from '@/types';

/**
 * SECURITY NOTE: `attempt.questions` is typed as `CandidateExamQuestion[]`
 * (see src/types/exam-taking.ts), which has no `correct_answer` or
 * `explanation` fields. This page must never import or render those from
 * the admin `Question`/`QuestionVersion` types - the backend simply does
 * not send them to candidates, and the frontend type system enforces that
 * this page cannot accidentally reference them either.
 */

const AUTOSAVE_DELAY_MS = 800;

export function ExamTakingPage() {
  const { examId } = useParams<{ examId: string }>();
  const navigate = useNavigate();
  const numericExamId = Number(examId);

  const { data: attempt, isLoading, isError } = useStartAttempt(numericExamId);
  const saveAnswerMutation = useSaveAnswer(attempt?.id ?? 0);
  const submitMutation = useSubmitAttempt(attempt?.id ?? 0);

  const [answers, setAnswers] = useState<Record<number, string>>({});
  const [currentIndex, setCurrentIndex] = useState(0);
  const [isConfirmOpen, setIsConfirmOpen] = useState(false);
  const hasAutoSubmittedRef = useRef(false);
  // Guard so saved answers hydrate exactly once per attempt, after the
  // page's own navigation/typing has not already diverged.
  const hydratedAttemptRef = useRef<number | null>(null);

  const questions: CandidateExamQuestion[] = attempt?.questions ?? [];
  const currentQuestion = questions[currentIndex];

  // Resuming an attempt (page reload mid-exam): the backend returns the
  // candidate's stored answers but the local state starts empty, so every
  // previously answered question rendered unanswered and "x / y answered"
  // lied. Hydrate local state from the loaded attempt exactly once per
  // attempt id. Local edits made before that hydration are respected
  // (hydration only fills in blanks).
  useEffect(() => {
    if (!attempt || hydratedAttemptRef.current === attempt.id) return;
    hydratedAttemptRef.current = attempt.id;

    const savedAnswers = attempt.answers
      .filter((a) => a.answer !== null && a.answer !== '')
      .reduce<Record<number, string>>((acc, a) => {
        acc[a.question_id] = a.answer as string;
        return acc;
      }, {});

    if (Object.keys(savedAnswers).length > 0) {
      setAnswers((prev) => ({ ...savedAnswers, ...prev }));
    }
  }, [attempt]);

  const handleFinalSubmit = useCallback(() => {
    if (hasAutoSubmittedRef.current) return;
    hasAutoSubmittedRef.current = true;
    submitMutation.mutate(undefined, {
      onSuccess: () => navigate(`/exams/${numericExamId}/results`, { replace: true }),
    });
  }, [submitMutation, navigate, numericExamId]);

  const secondsRemaining = useCountdown(attempt?.expires_at, handleFinalSubmit);

  const debouncedSave = useMemo(
    () =>
      debounce((questionId: number, answer: string) => {
        saveAnswerMutation.mutate({ questionId, answer });
      }, AUTOSAVE_DELAY_MS),
    [saveAnswerMutation],
  );

  const handleAnswerChange = (questionId: number, value: string) => {
    setAnswers((prev) => ({ ...prev, [questionId]: value }));
    debouncedSave(questionId, value);
  };

  if (isLoading) {
    return <Spinner label="Starting your exam attempt…" size="lg" />;
  }

  if (isError || !attempt) {
    return (
      <div className="rounded-md bg-red-50 p-4 text-sm text-red-700" role="alert">
        Unable to start this exam attempt. It may have already been submitted or the exam window
        has closed.
      </div>
    );
  }

  const answeredCount = Object.keys(answers).length;

  return (
    <div className="grid grid-cols-1 gap-6 lg:grid-cols-[220px_1fr]">
      <aside className="order-2 lg:order-1">
        <div className="mb-4 rounded-md border border-brand-200 bg-brand-50 p-3 text-center">
          <p className="text-xs text-brand-700">Time remaining</p>
          <p className="text-2xl font-bold text-brand-700" aria-live="polite">
            {formatCountdown(secondsRemaining)}
          </p>
        </div>
        <p className="mb-2 text-sm text-gray-500">
          {answeredCount} / {questions.length} answered
        </p>
        <nav className="grid grid-cols-5 gap-2 lg:grid-cols-4">
          {questions.map((question, index) => {
            const isAnswered = answers[question.id] !== undefined && answers[question.id] !== '';
            return (
              <button
                key={question.id}
                type="button"
                onClick={() => setCurrentIndex(index)}
                className={`rounded-md border px-2 py-1.5 text-sm font-medium ${
                  index === currentIndex
                    ? 'border-brand-600 bg-brand-600 text-white'
                    : isAnswered
                      ? 'border-green-300 bg-green-50 text-green-700'
                      : 'border-gray-300 bg-white text-gray-600'
                }`}
                aria-current={index === currentIndex}
              >
                {index + 1}
              </button>
            );
          })}
        </nav>
      </aside>

      <section className="order-1 lg:order-2">
        {currentQuestion && (
          <div className="rounded-lg border border-gray-200 bg-white p-6 shadow-sm">
            <p className="mb-1 text-sm text-gray-500">
              Question {currentIndex + 1} of {questions.length} · {currentQuestion.marks} mark
              {currentQuestion.marks === 1 ? '' : 's'}
            </p>
            <p className="mb-4 text-lg text-gray-900">{currentQuestion.question_text}</p>

            {currentQuestion.question_type === 'mcq' && currentQuestion.options && (
              <div className="flex flex-col gap-2">
                {currentQuestion.options.map((option) => (
                  <label
                    key={option.key}
                    className="flex items-center gap-2 rounded-md border border-gray-200 p-3 hover:bg-gray-50"
                  >
                    <input
                      type="radio"
                      name={`question-${currentQuestion.id}`}
                      value={option.key}
                      checked={answers[currentQuestion.id] === option.key}
                      onChange={() => handleAnswerChange(currentQuestion.id, option.key)}
                    />
                    <span>
                      <strong>{option.key}.</strong> {option.text}
                    </span>
                  </label>
                ))}
              </div>
            )}

            {currentQuestion.question_type === 'true_false' && (
              <div className="flex gap-4">
                {['true', 'false'].map((value) => (
                  <label key={value} className="flex items-center gap-2">
                    <input
                      type="radio"
                      name={`question-${currentQuestion.id}`}
                      value={value}
                      checked={answers[currentQuestion.id] === value}
                      onChange={() => handleAnswerChange(currentQuestion.id, value)}
                    />
                    <span className="capitalize">{value}</span>
                  </label>
                ))}
              </div>
            )}

            {currentQuestion.question_type === 'essay' && (
              <textarea
                rows={6}
                value={answers[currentQuestion.id] ?? ''}
                onChange={(event) => handleAnswerChange(currentQuestion.id, event.target.value)}
                className={inputClassName}
                placeholder="Type your answer here…"
              />
            )}

            <div className="mt-6 flex justify-between">
              <Button
                variant="secondary"
                disabled={currentIndex === 0}
                onClick={() => setCurrentIndex((i) => Math.max(0, i - 1))}
              >
                Previous
              </Button>
              {currentIndex < questions.length - 1 ? (
                <Button onClick={() => setCurrentIndex((i) => Math.min(questions.length - 1, i + 1))}>
                  Next
                </Button>
              ) : (
                <Button variant="primary" onClick={() => setIsConfirmOpen(true)}>
                  Submit exam
                </Button>
              )}
            </div>
          </div>
        )}
      </section>

      <Modal
        isOpen={isConfirmOpen}
        title="Submit exam?"
        onClose={() => setIsConfirmOpen(false)}
        footer={
          <>
            <Button variant="secondary" onClick={() => setIsConfirmOpen(false)}>
              Keep working
            </Button>
            <Button
              variant="primary"
              isLoading={submitMutation.isPending}
              onClick={() => {
                setIsConfirmOpen(false);
                handleFinalSubmit();
              }}
            >
              Yes, submit
            </Button>
          </>
        }
      >
        <p className="text-sm text-gray-600">
          You have answered {answeredCount} of {questions.length} questions. Once submitted, you
          cannot change your answers. Are you sure you want to submit?
        </p>
      </Modal>
    </div>
  );
}

export default ExamTakingPage;
