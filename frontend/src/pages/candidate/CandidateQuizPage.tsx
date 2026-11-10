import { useCallback, useEffect, useRef, useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import { Navigate, useNavigate } from 'react-router-dom';
import { getAttempt, getClock, getReview, saveAnswer, submitAttempt } from '@/api/candidate';
import { AuthCard } from '@/components/AuthCard';
import { Spinner } from '@/components/Spinner';
import { useCandidateSignOut } from '@/pages/candidate/useCandidateSignOut';
import type { ApiError, CandidateAttempt, CandidateResult } from '@/types';

/** Unsent saves are retried this often (ms). */
const RETRY_MS = 3000;

/** The deadline is re-checked this often (ms), in case time was added. */
const CLOCK_MS = 30_000;

type Entry = { answer: string | null; change: number };

/** "1:05:09" or "42:07" */
function clock(ms: number): string {
  const total = Math.max(0, Math.ceil(ms / 1000));
  const h = Math.floor(total / 3600);
  const m = Math.floor((total % 3600) / 60);
  const s = total % 60;
  const pad = (n: number) => String(n).padStart(2, '0');
  return h > 0 ? `${h}:${pad(m)}:${pad(s)}` : `${m}:${pad(s)}`;
}

/** After submitting: the mark and whether it passes, then the answers to review. */
export function QuizResult({ title, result }: { title: string; result: CandidateResult }) {
  const [reviewing, setReviewing] = useState(false);
  const signOut = useCandidateSignOut('You have signed out. Sign in again with your code to see your result while the quiz is open.');
  if (reviewing) return <AnswerReview title={title} onBack={() => setReviewing(false)} onSignOut={() => signOut.mutate()} />;

  return (
    <AuthCard icon={result.passed ? 'check' : 'x'} tone={result.passed ? 'ok' : 'bad'} title={title} lead="Your quiz has been submitted.">
      <p className="mb-1 text-4xl font-semibold text-gray-900">
        {result.score} <span className="text-2xl font-normal text-gray-500">/ {result.max_score}</span>
      </p>
      <p className="mb-4 text-lg text-gray-700">{Number(result.percent).toFixed(result.percent % 1 === 0 ? 0 : 1)}%</p>
      <p className={`mb-4 text-base font-semibold ${result.passed ? 'text-green-700' : 'text-red-700'}`} role="status">
        {result.passed ? 'Passed' : 'Not passed'}
        <span className="block text-sm font-normal text-gray-600">The pass mark is {result.pass_mark_percent}%.</span>
      </p>
      <button type="button" className="btn block mb-3" onClick={() => setReviewing(true)}>
        Review your answers
      </button>
      <p className="text-sm text-gray-600">
        You can sign in again with your code to see this result until the quiz closes.
      </p>
      <button type="button" className="back mt-4" onClick={() => signOut.mutate()} disabled={signOut.isPending}>
        Sign out
      </button>
    </AuthCard>
  );
}

/** Each question with the candidate's answer and the correct one. On screen only. */
function AnswerReview({ title, onBack, onSignOut }: { title: string; onBack: () => void; onSignOut: () => void }) {
  const { data, isLoading, error } = useQuery({ queryKey: ['candidate-review'], queryFn: getReview, retry: false });

  if (isLoading) return <Spinner label="Loading your answers…" />;
  if (error || !data) {
    return (
      <AuthCard icon="warn" tone="bad" title={title} lead={(error as ApiError | null)?.message ?? 'Your answers could not be loaded.'}>
        <button type="button" className="btn block" onClick={onBack}>
          Back to your result
        </button>
      </AuthCard>
    );
  }

  return (
    <div className="min-h-screen bg-gray-50">
      <header className="sticky top-0 z-10 border-b border-gray-200 bg-white">
        <div className="mx-auto flex max-w-3xl flex-wrap items-center gap-3 px-4 py-3">
          <div className="min-w-0 flex-1">
            <h1 className="truncate text-base font-semibold text-gray-900">{title}: your answers</h1>
            <p className="text-sm text-gray-600">
              {data.result.score} of {data.result.max_score} correct
            </p>
          </div>
          <button type="button" className="back" onClick={onBack}>
            Back to your result
          </button>
          <button type="button" className="back" onClick={onSignOut}>
            Sign out
          </button>
        </div>
      </header>

      <main className="mx-auto max-w-3xl px-4 py-6">
        <ol className="flex flex-col gap-4">
          {data.questions.map((question) => {
            const verdict =
              question.answer === null
                ? { text: 'Not answered', tone: 'text-gray-600' }
                : question.is_correct
                  ? { text: 'Correct', tone: 'text-green-700' }
                  : { text: 'Wrong', tone: 'text-red-700' };
            return (
              <li key={question.position} className="rounded-lg border border-gray-200 bg-white p-5">
                <p className="mb-1 text-xs text-gray-500">
                  Question {question.position} · <b className={verdict.tone}>{verdict.text}</b>
                </p>
                <p className="mb-3 whitespace-pre-line text-gray-900">{question.question_text}</p>
                <ul className="flex flex-col gap-2">
                  {question.options.map((option) => {
                    const correct = option.key === question.correct_answer;
                    const chosen = option.key === question.answer;
                    return (
                      <li
                        key={option.key}
                        className={`flex items-start justify-between gap-3 rounded-md border px-3 py-2 text-sm ${
                          correct
                            ? 'border-green-600 bg-green-50 text-gray-900'
                            : chosen
                              ? 'border-red-400 bg-red-50 text-gray-900'
                              : 'border-gray-200 text-gray-700'
                        }`}
                      >
                        <span>
                          {question.question_type === 'mcq' && <b className="mr-1">{option.key}.</b>}
                          {option.text}
                        </span>
                        <span className="shrink-0 text-xs font-medium">
                          {chosen && <span className={correct ? 'text-green-700' : 'text-red-700'}>Your answer</span>}
                          {chosen && correct && ' · '}
                          {correct && <span className="text-green-700">Correct answer</span>}
                        </span>
                      </li>
                    );
                  })}
                </ul>
                {question.explanation && (
                  <p className="mt-3 rounded-md bg-gray-50 p-3 text-sm text-gray-700">{question.explanation}</p>
                )}
              </li>
            );
          })}
        </ol>
        <button type="button" className="btn block mt-6" onClick={onBack}>
          Back to your result
        </button>
      </main>
    </div>
  );
}

/**
 * The quiz itself: every question in one list, a countdown kept to the
 * server's clock, and each answer saved the moment it is chosen. Saves that
 * can't reach the server (network down) wait in the browser, also in local
 * storage in case the page is reloaded, and are retried until they arrive.
 */
export function CandidateQuizPage() {
  const { data, isLoading, error } = useQuery({
    queryKey: ['candidate-attempt'],
    queryFn: getAttempt,
    retry: false,
    refetchOnWindowFocus: false,
  });

  if (isLoading) return <Spinner label="Loading your questions…" />;
  if (error || !data) {
    const apiError = error as ApiError | null;
    if (apiError?.status === 401) {
      return <Navigate to="/quiz" replace state={{ notice: apiError.code === 'signed_in_elsewhere' ? apiError.message : undefined }} />;
    }
    return <Navigate to="/quiz/start" replace />;
  }

  return <QuizSheet data={data} />;
}

/** Questions shown at a time; the numbers beside them jump between pages. */
const QUESTIONS_PER_PAGE = 10;

function QuizSheet({ data }: { data: CandidateAttempt }) {
  const navigate = useNavigate();
  const [page, setPage] = useState(1);
  const pages = Math.max(1, Math.ceil(data.questions.length / QUESTIONS_PER_PAGE));
  const onPage = data.questions.slice((page - 1) * QUESTIONS_PER_PAGE, page * QUESTIONS_PER_PAGE);
  const listTop = useRef<HTMLDivElement>(null);
  // Go to a page (and, from the numbers beside, to one question on it).
  const goTo = (next: number, position?: number) => {
    setPage(next);
    requestAnimationFrame(() => {
      const target = position !== undefined ? document.getElementById(`question-${position}`) : listTop.current;
      target?.scrollIntoView?.({ behavior: 'smooth', block: 'start' });
    });
  };
  const storageKey = `quiz-unsaved:${data.attempt.started_at}`;

  // Answers the browser knows about, plus any left unsent by a reload.
  const [initial] = useState(() => {
    const answers: Record<number, Entry> = {};
    for (const q of data.questions) answers[q.position] = { answer: q.answer, change: q.change_number };
    const unsent = new Map<number, Entry>();
    try {
      const stored = JSON.parse(localStorage.getItem(storageKey) ?? '[]') as [number, Entry][];
      for (const [position, entry] of stored) {
        if (answers[position] && entry.change > answers[position].change) {
          answers[position] = entry;
          unsent.set(position, entry);
        }
      }
    } catch {
      // Storage unavailable or unreadable: the server's copy is used.
    }
    return { answers, unsent };
  });
  const [answers, setAnswers] = useState(initial.answers);
  const pending = useRef(initial.unsent);
  // Which questions have an answer not yet saved on the server (for the panel).
  const [unsaved, setUnsaved] = useState<ReadonlySet<number>>(() => new Set(initial.unsent.keys()));
  const pendingCount = unsaved.size;
  const [offline, setOffline] = useState(false);
  const [locked, setLocked] = useState(data.attempt.submitted_at !== null);
  const flushRun = useRef<Promise<boolean> | null>(null);
  const [result, setResult] = useState<CandidateResult | null>(data.result);
  const [submitting, setSubmitting] = useState(false);
  const [submitError, setSubmitError] = useState<string | null>(null);
  const handingIn = useRef(false);
  const signOut = useCandidateSignOut(
    'You have signed out. Your answers are saved; sign in again with your code to carry on before your time runs out.',
  );

  // Countdown on the server's clock (the computer's may be wrong).
  const [offset, setOffset] = useState(() => new Date(data.attempt.server_now).getTime() - Date.now());
  // The deadline can move: a moderator may give extra time.
  const [deadline, setDeadline] = useState(() => new Date(data.attempt.deadline_at).getTime());
  const [now, setNow] = useState(() => Date.now() + offset);
  useEffect(() => {
    const timer = setInterval(() => setNow(Date.now() + offset), 1000);
    return () => clearInterval(timer);
  }, [offset]);

  /** Ask the server for the deadline as it stands. True if there is time left. */
  const checkClock = useCallback(async (): Promise<boolean> => {
    try {
      const clock = await getClock();
      const serverOffset = new Date(clock.server_now).getTime() - Date.now();
      setOffset(serverOffset);
      setDeadline(new Date(clock.deadline_at).getTime());
      const timeLeft = clock.submitted_at === null && new Date(clock.deadline_at).getTime() > Date.now() + serverOffset;
      if (timeLeft) setLocked(false);
      return timeLeft;
    } catch {
      return false; // can't tell; carry on as before
    }
  }, []);
  useEffect(() => {
    const poll = setInterval(() => void checkClock(), CLOCK_MS);
    return () => clearInterval(poll);
  }, [checkClock]);
  const remaining = deadline - now;
  const timeUp = remaining <= 0;
  const closed = locked || timeUp;

  const remember = useCallback(() => {
    try {
      if (pending.current.size === 0) localStorage.removeItem(storageKey);
      else localStorage.setItem(storageKey, JSON.stringify([...pending.current]));
    } catch {
      // Not critical: the save is still retried while the page stays open.
    }
    setUnsaved(new Set(pending.current.keys()));
  }, [storageKey]);

  const signedOut = useCallback(
    (apiError: ApiError) =>
      navigate('/quiz', {
        replace: true,
        state: { notice: apiError.code === 'signed_in_elsewhere' ? apiError.message : 'Sign in again to carry on.' },
      }),
    [navigate],
  );

  /** Send every unsent answer once, in order. True if nothing failed. */
  const sendPending = useCallback(async (): Promise<boolean> => {
    let failed = false;
    try {
      for (const [position, entry] of [...pending.current]) {
        try {
          await saveAnswer(position, entry.answer, entry.change);
          if (pending.current.get(position)?.change === entry.change) pending.current.delete(position);
        } catch (error) {
          const apiError = error as ApiError;
          if (apiError.status === 401) {
            signedOut(apiError);
            return false;
          }
          if (apiError.code === 'time_up' || apiError.code === 'submitted') {
            pending.current.clear();
            setLocked(true);
            break;
          }
          if (apiError.status === 422 || apiError.status === 404) {
            pending.current.delete(position); // refused for good; retrying won't help
            continue;
          }
          failed = true; // no connection or a server hiccup: try again shortly
          break;
        }
      }
    } finally {
      setOffline(failed);
      remember();
    }
    return !failed;
  }, [remember, signedOut]);

  /** One send at a time; callers can wait for it. */
  const flush = useCallback((): Promise<void> => {
    if (flushRun.current) return flushRun.current.then(() => undefined);
    if (pending.current.size === 0) return Promise.resolve();
    const run = sendPending().finally(() => {
      flushRun.current = null;
    });
    flushRun.current = run;
    // Answers chosen while this round was sending go straight out too.
    return run.then((ok) => (ok && pending.current.size > 0 ? flush() : undefined));
  }, [sendPending]);

  /** Hand in: unsent answers first, then submit (marked on the server). */
  const handIn = useCallback(
    async (auto: boolean) => {
      if (handingIn.current) return;
      handingIn.current = true;
      setSubmitting(true);
      setSubmitError(null);
      try {
        await flush();
        // Time added at the last moment: carry on instead of handing in.
        if (auto && (await checkClock())) return;
        if (!auto && pending.current.size > 0) {
          setSubmitError("Some answers aren't saved yet because the server can't be reached. Wait until they are, then submit.");
          return;
        }
        const marked = await submitAttempt();
        try {
          localStorage.removeItem(storageKey);
        } catch {
          // Nothing to clean up.
        }
        setResult(marked);
      } catch (error) {
        const apiError = error as ApiError;
        if (apiError.status === 401) {
          signedOut(apiError);
          return;
        }
        // At time-up this is retried; the server also submits on its own.
        if (!auto) setSubmitError(`The quiz could not be submitted: ${apiError.message} Try again.`);
      } finally {
        handingIn.current = false;
        setSubmitting(false);
      }
    },
    [checkClock, flush, signedOut, storageKey],
  );

  useEffect(() => {
    void flush();
    const retry = setInterval(() => void flush(), RETRY_MS);
    const online = () => void flush();
    window.addEventListener('online', online);
    return () => {
      clearInterval(retry);
      window.removeEventListener('online', online);
    };
  }, [flush]);

  // Time is up (or the server already submitted): hand in, retrying until it works.
  useEffect(() => {
    if (!closed || result) return;
    void handIn(true);
    const retry = setInterval(() => void handIn(true), 2 * RETRY_MS);
    return () => clearInterval(retry);
  }, [closed, result, handIn]);

  // Closing the tab with unsent answers: ask first.
  useEffect(() => {
    if (pendingCount === 0 || result) return;
    const warn = (event: BeforeUnloadEvent) => event.preventDefault();
    window.addEventListener('beforeunload', warn);
    return () => window.removeEventListener('beforeunload', warn);
  }, [pendingCount, result]);

  const choose = (position: number, answer: string) => {
    if (closed) return;
    const entry = { answer, change: (answers[position]?.change ?? 0) + 1 };
    setAnswers((current) => ({ ...current, [position]: entry }));
    pending.current.set(position, entry);
    remember();
    void flush();
  };

  const answered = Object.values(answers).filter((entry) => entry.answer !== null).length;
  const total = data.questions.length;

  if (result) return <QuizResult title={data.quiz.title} result={result} />;

  // Unsent answers go out first; signing out never stops the clock.
  const confirmSignOut = async () => {
    await flush();
    const message =
      pending.current.size > 0
        ? "Some answers aren't saved yet because the server can't be reached. If you sign out now, they are only kept on this computer. Sign out anyway?"
        : 'Sign out? Your answers are saved, and your time keeps running. Sign in again with your code to carry on before it runs out.';
    if (window.confirm(message)) signOut.mutate();
  };

  const confirmSubmit = () => {
    const unanswered = total - answered;
    const message =
      (unanswered > 0
        ? `You have answered ${answered} of ${total} questions. ${unanswered === 1 ? '1 question is' : `${unanswered} questions are`} unanswered and will score nothing.\n\n`
        : '') + "Once you submit, you can't change your answers. Submit now?";
    if (window.confirm(message)) void handIn(false);
  };

  const status = closed
    ? pendingCount > 0
      ? { tone: 'text-amber-700', text: 'Time is up. Saving your last answers…' }
      : { tone: 'text-gray-700', text: 'Time is up. Your answers are saved.' }
    : offline
      ? { tone: 'text-amber-700', text: "Not saved yet: can't reach the server. Keep going; your answers save when it's back." }
      : pendingCount > 0
        ? { tone: 'text-gray-500', text: 'Saving…' }
        : { tone: 'text-green-700', text: 'All answers saved' };

  return (
    <div className="min-h-screen bg-gray-50">
      <header className="sticky top-0 z-10 border-b border-gray-200 bg-white">
        <div className="mx-auto flex max-w-5xl flex-wrap items-center gap-x-6 gap-y-1 px-4 py-3">
          <div className="min-w-0 flex-1">
            <h1 className="truncate text-base font-semibold text-gray-900">{data.quiz.title}</h1>
            <p className="text-sm text-gray-600">
              {answered} of {total} answered · <span className={status.tone} role="status">{status.text}</span>
            </p>
          </div>
          <div className="text-right">
            <p className="text-xs text-gray-500">{timeUp ? 'Time' : 'Time left'}</p>
            <p
              className={`font-mono text-2xl font-semibold tabular-nums ${remaining < 5 * 60_000 ? 'text-red-700' : 'text-gray-900'}`}
              aria-live={remaining < 60_000 ? 'polite' : 'off'}
            >
              {timeUp ? "Time's up" : clock(remaining)}
            </p>
          </div>
          <button type="button" className="back" onClick={confirmSignOut} disabled={signOut.isPending}>
            Sign out
          </button>
        </div>
      </header>

      <main className="mx-auto max-w-5xl px-4 py-6 lg:grid lg:grid-cols-[minmax(0,1fr)_15rem] lg:items-start lg:gap-6">
        <AnswerPanel
          questions={data.questions.map((question) => question.position)}
          answers={answers}
          unsaved={unsaved}
          offline={offline}
          onPage={onPage.map((question) => question.position)}
          onJump={(position) => goTo(Math.ceil(position / QUESTIONS_PER_PAGE), position)}
        />
        <div className="scroll-mt-24 lg:order-1" ref={listTop}>
        <ol className="flex flex-col gap-4">
          {onPage.map((question) => {
            const chosen = answers[question.position]?.answer ?? null;
            return (
              <li
                key={question.position}
                id={`question-${question.position}`}
                className="scroll-mt-24 rounded-lg border border-gray-200 bg-white p-5"
              >
                <fieldset disabled={closed}>
                  <legend className="mb-3 text-gray-900">
                    <span className="mb-1 block text-xs font-medium text-gray-700">
                      Question {question.position}
                      {chosen === null && !closed && <span className="ml-2 text-amber-700">Not answered</span>}
                    </span>
                    <span className="whitespace-pre-line">{question.question_text}</span>
                  </legend>
                  <div className="flex flex-col gap-2">
                    {question.options.map((option) => {
                      const selected = chosen === option.key;
                      return (
                        <label
                          key={option.key}
                          className={`flex cursor-pointer items-start gap-3 rounded-md border px-3 py-2 text-sm ${
                            selected ? 'border-brand-600 bg-brand-50 text-gray-900' : 'border-gray-200 text-gray-800 hover:bg-gray-50'
                          } ${closed ? 'cursor-default opacity-80' : ''}`}
                        >
                          <input
                            type="radio"
                            className="mt-0.5"
                            name={`q${question.position}`}
                            value={option.key}
                            checked={selected}
                            onChange={() => choose(question.position, option.key)}
                          />
                          <span>
                            {question.question_type === 'mcq' && <b className="mr-1">{option.key}.</b>}
                            {option.text}
                          </span>
                        </label>
                      );
                    })}
                  </div>
                </fieldset>
              </li>
            );
          })}
        </ol>

        {pages > 1 && (
          <nav className="mt-4 flex items-center justify-between gap-3" aria-label="Question pages">
            <button type="button" className="btn ghost" disabled={page === 1} onClick={() => goTo(page - 1)}>
              Previous
            </button>
            <span className="text-sm text-gray-700">
              Questions {(page - 1) * QUESTIONS_PER_PAGE + 1} to {Math.min(page * QUESTIONS_PER_PAGE, total)} of {total}
            </span>
            <button type="button" className="btn ghost" disabled={page === pages} onClick={() => goTo(page + 1)}>
              Next
            </button>
          </nav>
        )}

        <section className="mt-6 rounded-lg border border-gray-200 bg-white p-5 text-sm text-gray-700">
          {closed ? (
            <p role="status">Time is up. Your answers are saved and your quiz is being submitted…</p>
          ) : (
            <>
              <p className="mb-4">
                {answered === total
                  ? 'You have answered every question.'
                  : `You have answered ${answered} of ${total} questions.`}{' '}
                Your answers are saved as you choose them; if this computer stops, sign in again on any
                computer before the time runs out. When you are done, submit. If the time runs out first,
                your quiz is submitted for you.
              </p>
              {submitError && (
                <p className="notice mb-3" role="alert">
                  {submitError}
                </p>
              )}
              <button type="button" className="btn block" disabled={submitting} onClick={confirmSubmit}>
                {submitting ? 'Submitting...' : 'Submit quiz'}
              </button>
            </>
          )}
        </section>
        </div>
      </main>
    </div>
  );
}

/**
 * Beside the questions: every question number, showing whether it is
 * answered and saved on the server, answered but still saving, or not yet
 * answered. A number jumps to its question (and its page).
 */
function AnswerPanel({
  questions,
  answers,
  unsaved,
  offline,
  onPage,
  onJump,
}: {
  questions: number[];
  answers: Record<number, Entry>;
  unsaved: ReadonlySet<number>;
  offline: boolean;
  /** The questions on the page being shown (marked for screen readers). */
  onPage: number[];
  onJump: (position: number) => void;
}) {
  const state = (position: number) =>
    answers[position]?.answer == null ? 'empty' : unsaved.has(position) ? 'saving' : 'saved';
  const counts = questions.reduce(
    (acc, position) => ({ ...acc, [state(position)]: acc[state(position)] + 1 }),
    { saved: 0, saving: 0, empty: 0 },
  );
  const styles = {
    saved: 'border-green-600 bg-green-600 text-white',
    saving: 'border-amber-500 bg-amber-100 text-amber-900',
    empty: 'border-gray-300 bg-white text-gray-900 hover:bg-gray-50',
  };
  const words = {
    saved: 'answered and saved',
    saving: offline ? 'answered, waiting to save' : 'answered, saving',
    empty: 'not answered',
  };

  return (
    <aside className="mb-4 rounded-lg border border-gray-200 bg-white p-4 lg:sticky lg:top-24 lg:order-2 lg:mb-0" aria-label="Your answers">
      <h2 className="mb-3 text-sm font-semibold text-gray-900">Your answers</h2>
      <ol className="grid grid-cols-8 gap-1.5 sm:grid-cols-10 lg:grid-cols-5">
        {questions.map((position) => (
          <li key={position}>
            <button
              type="button"
              className={`flex h-8 w-full items-center justify-center rounded border text-xs font-semibold tabular-nums ${styles[state(position)]}`}
              aria-current={onPage.includes(position) ? 'true' : undefined}
              title={`Question ${position}: ${words[state(position)]}`}
              aria-label={`Question ${position}: ${words[state(position)]}`}
              onClick={() => onJump(position)}
            >
              {position}
            </button>
          </li>
        ))}
      </ol>
      <ul className="mt-3 flex flex-col gap-1 text-xs text-gray-700">
        <li className="flex items-center gap-2">
          <span className={`h-3 w-3 rounded-sm border ${styles.saved}`} aria-hidden="true" />
          Saved: {counts.saved}
        </li>
        <li className="flex items-center gap-2">
          <span className={`h-3 w-3 rounded-sm border ${styles.saving}`} aria-hidden="true" />
          {offline ? 'Waiting to save' : 'Saving'}: {counts.saving}
        </li>
        <li className="flex items-center gap-2">
          <span className={`h-3 w-3 rounded-sm border ${styles.empty}`} aria-hidden="true" />
          Not answered: {counts.empty}
        </li>
      </ul>
    </aside>
  );
}
