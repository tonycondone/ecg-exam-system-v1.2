import { useCallback, useEffect, useRef, useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import { Navigate, useNavigate } from 'react-router-dom';
import { getAttempt, saveAnswer } from '@/api/candidate';
import { Spinner } from '@/components/Spinner';
import type { ApiError, CandidateAttempt } from '@/types';

/** Unsent saves are retried this often (ms). */
const RETRY_MS = 3000;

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

function QuizSheet({ data }: { data: CandidateAttempt }) {
  const navigate = useNavigate();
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
  const [pendingCount, setPendingCount] = useState(initial.unsent.size);
  const [offline, setOffline] = useState(false);
  const [locked, setLocked] = useState(data.attempt.submitted_at !== null);
  const flushing = useRef(false);

  // Countdown on the server's clock (the computer's may be wrong).
  const [offset] = useState(() => new Date(data.attempt.server_now).getTime() - Date.now());
  const deadline = new Date(data.attempt.deadline_at).getTime();
  const [now, setNow] = useState(() => Date.now() + offset);
  useEffect(() => {
    const timer = setInterval(() => setNow(Date.now() + offset), 1000);
    return () => clearInterval(timer);
  }, [offset]);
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
    setPendingCount(pending.current.size);
  }, [storageKey]);

  const flush = useCallback(async () => {
    if (flushing.current || pending.current.size === 0) return;
    flushing.current = true;
    let failed = false;
    try {
      for (const [position, entry] of [...pending.current]) {
        try {
          await saveAnswer(position, entry.answer, entry.change);
          if (pending.current.get(position)?.change === entry.change) pending.current.delete(position);
        } catch (error) {
          const apiError = error as ApiError;
          if (apiError.status === 401) {
            navigate('/quiz', {
              replace: true,
              state: { notice: apiError.code === 'signed_in_elsewhere' ? apiError.message : 'Sign in again to carry on.' },
            });
            return;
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
      flushing.current = false;
      setOffline(failed);
      remember();
    }
    // Answers chosen while this round was sending go straight out too.
    if (!failed && pending.current.size > 0) void flush();
  }, [navigate, remember]);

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

  // Closing the tab with unsent answers: ask first.
  useEffect(() => {
    if (pendingCount === 0) return;
    const warn = (event: BeforeUnloadEvent) => event.preventDefault();
    window.addEventListener('beforeunload', warn);
    return () => window.removeEventListener('beforeunload', warn);
  }, [pendingCount]);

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
        <div className="mx-auto flex max-w-3xl flex-wrap items-center gap-x-6 gap-y-1 px-4 py-3">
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
        </div>
      </header>

      <main className="mx-auto max-w-3xl px-4 py-6">
        <ol className="flex flex-col gap-4">
          {data.questions.map((question) => {
            const chosen = answers[question.position]?.answer ?? null;
            return (
              <li key={question.position} className="rounded-lg border border-gray-200 bg-white p-5">
                <fieldset disabled={closed}>
                  <legend className="mb-3 text-gray-900">
                    <span className="mb-1 block text-xs text-gray-500">
                      Question {question.position} of {total}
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

        <section className="mt-6 rounded-lg border border-gray-200 bg-white p-5 text-sm text-gray-700">
          {closed ? (
            <p>Time is up. Your answers are saved.</p>
          ) : (
            <p>
              Your answers are saved as you choose them. If this computer stops, sign in again on any computer
              before the time runs out and carry on. Submitting is being built; until then, your answers
              stand as saved when the time runs out.
            </p>
          )}
        </section>
      </main>
    </div>
  );
}
