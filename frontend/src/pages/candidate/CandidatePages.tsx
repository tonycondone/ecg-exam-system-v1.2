import { useState } from 'react';
import type { FormEvent } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Navigate, useLocation, useNavigate } from 'react-router-dom';
import { candidateSignIn, getCandidateSession, startAttempt } from '@/api/candidate';
import { useCandidateSignOut } from '@/pages/candidate/useCandidateSignOut';
import { AuthCard } from '@/components/AuthCard';
import { Spinner } from '@/components/Spinner';
import { QuizResult } from '@/pages/candidate/CandidateQuizPage';
import logo from '@/assets/ecg-logo.png';
import { formatDateTime } from '@/utils/formatDate';
import type { ApiError } from '@/types';

/** "1 hour 30 minutes" */
function minutesLabel(total: number): string {
  const hours = Math.floor(total / 60);
  const minutes = total % 60;
  return [hours && `${hours} ${hours === 1 ? 'hour' : 'hours'}`, minutes && `${minutes} ${minutes === 1 ? 'minute' : 'minutes'}`]
    .filter(Boolean)
    .join(' ');
}

/**
 * Quiz candidates sign in here with their email and the access code they
 * were emailed. Separate from the staff log in: candidates have no account.
 */
export function CandidateSignInPage() {
  const navigate = useNavigate();
  const location = useLocation();
  const queryClient = useQueryClient();
  const [email, setEmail] = useState('');
  const [code, setCode] = useState('');
  const notice = (location.state as { notice?: string } | null)?.notice;

  const signIn = useMutation({
    mutationFn: () => candidateSignIn(email.trim(), code),
    onSuccess: (session) => {
      queryClient.setQueryData(['candidate-session'], session);
      navigate('/quiz/start', { replace: true });
    },
  });
  const error = signIn.error as ApiError | null;
  const message = error ? (error.errors ? Object.values(error.errors).flat()[0] : error.message) : null;

  const onSubmit = (event: FormEvent) => {
    event.preventDefault();
    if (email.trim() !== '' && code.trim() !== '') signIn.mutate();
  };

  return (
    <main className="login">
      <section className="login-form">
        <div>
          <div className="brand">
            <img src={logo} alt="Electricity Company of Ghana" />
            <div>
              <b>Quiz</b>
              <span>ECG Training Centre</span>
            </div>
          </div>
          <h1>Sign in to your quiz</h1>
          <p className="mb-6 text-sm text-gray-600">Use the email address your access code was sent to.</p>

          <form onSubmit={onSubmit} noValidate>
            {message ? (
              <p className="notice" role="alert">
                {message}
              </p>
            ) : (
              notice && (
                <p className="notice info" role="status">
                  {notice}
                </p>
              )
            )}

            <div className="field">
              <label htmlFor="candidate-email">
                Email <i aria-hidden="true">*</i>
              </label>
              <input
                id="candidate-email"
                className="input"
                type="email"
                autoComplete="email"
                placeholder="you@example.com"
                value={email}
                onChange={(event) => setEmail(event.target.value)}
                required
              />
            </div>

            <div className="field">
              <label htmlFor="candidate-code">
                Access code <i aria-hidden="true">*</i>
              </label>
              <input
                id="candidate-code"
                className="input font-mono tracking-widest uppercase"
                autoComplete="one-time-code"
                autoCapitalize="characters"
                spellCheck={false}
                placeholder="XXXX-XXXX"
                maxLength={12}
                value={code}
                onChange={(event) => setCode(event.target.value.toUpperCase())}
                required
              />
            </div>

            <button
              type="submit"
              className="btn block"
              disabled={signIn.isPending || email.trim() === '' || code.trim() === ''}
            >
              {signIn.isPending ? 'Checking...' : 'Sign in'}
            </button>
          </form>
        </div>
      </section>
      <div className="login-art" aria-hidden="true" />
    </main>
  );
}

/**
 * After signing in: the quiz's details and instructions, then Start (or
 * Continue, after a reload or on another computer).
 */
export function CandidateStartPage() {
  const navigate = useNavigate();
  const queryClient = useQueryClient();
  const { data: session, isLoading, error } = useQuery({
    queryKey: ['candidate-session'],
    queryFn: getCandidateSession,
    retry: false,
  });
  const signOut = useCandidateSignOut();
  const start = useMutation({
    mutationFn: startAttempt,
    onSuccess: (data) => {
      queryClient.setQueryData(['candidate-attempt'], data);
      navigate('/quiz/take');
    },
  });

  if (isLoading) return <Spinner label="Loading your quiz…" />;

  if (error || !session) {
    const apiError = error as ApiError | null;
    const notice = apiError?.code === 'signed_in_elsewhere' ? apiError.message : undefined;
    return <Navigate to="/quiz" replace state={{ notice }} />;
  }

  const { candidate, quiz, attempt } = session;

  if (session.result) return <QuizResult title={quiz.title} result={session.result} />;

  return (
    <AuthCard icon="clock" title={quiz.title} lead={`Welcome, ${candidate.name}.`}>
      <dl className="mb-5 grid grid-cols-[auto_1fr] gap-x-6 gap-y-1 text-left text-sm">
        {quiz.job_role && (
          <>
            <dt className="text-gray-500">Job role</dt>
            <dd className="text-gray-900">{quiz.job_role}</dd>
          </>
        )}
        {quiz.question_count !== null && (
          <>
            <dt className="text-gray-500">Questions</dt>
            <dd className="text-gray-900">{quiz.question_count}</dd>
          </>
        )}
        <dt className="text-gray-500">Time allowed</dt>
        <dd className="text-gray-900">{minutesLabel(quiz.duration_minutes)}, from when you start</dd>
        <dt className="text-gray-500">Closes</dt>
        <dd className="text-gray-900">{formatDateTime(quiz.closes_at)}</dd>
        <dt className="text-gray-500">Pass mark</dt>
        <dd className="text-gray-900">{quiz.pass_mark_percent}%</dd>
      </dl>

      {quiz.instructions && (
        <div className="mb-5 rounded-md bg-gray-50 p-3 text-left text-sm whitespace-pre-line text-gray-700">
          <b className="mb-1 block text-gray-900">Instructions</b>
          {quiz.instructions}
        </div>
      )}

      <p className="mb-4 text-left text-sm text-gray-600">
        {attempt.state === 'in_progress'
          ? 'You have already started. Your answers so far are saved.'
          : 'The timer starts when you press Start. If your computer stops, sign in again on any computer to carry on where you left off.'}
      </p>

      {start.isError && (
        <p className="notice mb-3" role="alert">
          {(start.error as unknown as ApiError).message}
        </p>
      )}
      <button
        type="button"
        className="btn block"
        disabled={start.isPending || (attempt.state === 'not_started' && quiz.status !== 'open')}
        onClick={() => start.mutate()}
      >
        {start.isPending ? 'Starting...' : attempt.state === 'in_progress' ? 'Continue quiz' : 'Start quiz'}
      </button>

      <button type="button" className="back mt-4" onClick={() => signOut.mutate()} disabled={signOut.isPending}>
        Sign out
      </button>
    </AuthCard>
  );
}
