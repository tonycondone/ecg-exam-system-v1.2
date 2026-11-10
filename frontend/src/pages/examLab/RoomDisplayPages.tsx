import { useEffect, useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import { Link, useNavigate, useParams, useSearchParams } from 'react-router-dom';
import { getQuiz, listQuizzes } from '@/api/quizzes';
import { Button } from '@/components/Button';
import { LabHeader } from '@/features/examLab/labUi';
import { clock } from '@/features/examLab/labFormat';
import { inputClassName } from '@/utils/ui';
import type { Quiz } from '@/types';

/** What the projector shows: the quiz, its closing time and how many are sitting. Never names or answers. */
function Screen({ quiz, preview = false }: { quiz: Quiz; preview?: boolean }) {
  const closed = quiz.status === 'closed';

  return (
    <div
      className={`grid items-end gap-6 text-white ${preview ? 'rounded-lg p-8 sm:grid-cols-[1fr_auto]' : 'min-h-screen p-16 sm:grid-cols-[1fr_auto]'}`}
      style={{ background: '#0d1b3d' }}
    >
      <div className="min-w-0">
        <p className={preview ? 'text-sm' : 'text-2xl'} style={{ color: '#a9b8e0' }}>
          ECG exam lab
        </p>
        <p className={`mt-1 font-semibold ${preview ? 'text-3xl' : 'text-6xl leading-tight'}`}>
          {quiz.title}
        </p>
        <p className={`mt-4 ${preview ? 'text-sm' : 'text-2xl'}`} style={{ color: '#cfd8f0' }}>
          {closed
            ? 'This quiz has closed. Thank you.'
            : 'Sign in with your email and access code. Phones away until you hand in.'}
        </p>
      </div>
      <div className="text-right">
        <p className={preview ? 'text-sm' : 'text-2xl'} style={{ color: '#a9b8e0' }}>
          {closed ? 'Closed at' : quiz.status === 'scheduled' ? 'Opens at' : 'Quiz closes at'}
        </p>
        <p className={`font-semibold leading-none ${preview ? 'text-6xl' : 'text-[10rem]'}`}>
          {clock(quiz.status === 'scheduled' ? quiz.opens_at : quiz.closes_at)}
        </p>
        <p className={`mt-2 ${preview ? 'text-sm' : 'text-2xl'}`} style={{ color: '#cfd8f0' }}>
          {Math.max(0, (quiz.results?.started ?? 0) - (quiz.results?.submitted ?? 0))} sitting,{' '}
          {quiz.results?.submitted ?? 0} submitted
        </p>
      </div>
    </div>
  );
}

/** Choose an open quiz and put it on the lab projector, full screen. */
export function RoomDisplayPage() {
  const navigate = useNavigate();
  const [params, setParams] = useSearchParams();
  const { data: open } = useQuery({
    queryKey: ['quizzes', 'display-open'],
    queryFn: () => listQuizzes({ status: 'open', per_page: 50 }),
    refetchInterval: 15_000,
  });
  const quizzes = open?.data ?? [];
  const chosen = quizzes.find((q) => q.id === Number(params.get('quiz'))) ?? quizzes[0];

  return (
    <div className="mx-auto max-w-4xl">
      <LabHeader
        title="Room display"
        subtitle="A full-screen view for the projector in the lab. It shows no names or answers."
      />
      <section className="mb-6 rounded-lg border border-gray-200 bg-white p-5">
        {quizzes.length === 0 ? (
          <p className="text-sm text-gray-500">
            No quizzes are open right now. The display is for a quiz that is open.
          </p>
        ) : (
          <>
            <div className="flex flex-wrap items-end gap-3">
              <label className="min-w-72 flex-1">
                <span className="mb-1 block text-sm font-medium text-gray-700">Quiz to show</span>
                <select
                  className={`w-full ${inputClassName}`}
                  value={chosen?.id ?? ''}
                  onChange={(e) => setParams({ quiz: e.target.value })}
                >
                  {quizzes.map((q) => (
                    <option key={q.id} value={q.id}>
                      {q.title}, closes {clock(q.closes_at)}
                    </option>
                  ))}
                </select>
              </label>
              <Button
                onClick={() => {
                  if (!chosen) return;
                  void document.documentElement.requestFullscreen?.().catch(() => undefined);
                  navigate(`/room/${chosen.id}`);
                }}
              >
                Open full screen
              </Button>
            </div>
            <p className="mt-3 text-xs text-gray-500">
              Press Esc to leave full screen. It updates every 15 seconds on its own.
            </p>
          </>
        )}
      </section>
      {chosen && (
        <>
          <p className="mb-2 text-sm font-medium text-gray-700">Preview</p>
          <Screen quiz={chosen} preview />
        </>
      )}
    </div>
  );
}

/** The projector view itself, outside the app's menus. */
export function RoomScreenPage() {
  const { id } = useParams();
  const { data: quiz } = useQuery({
    queryKey: ['quizzes', Number(id), 'room'],
    queryFn: () => getQuiz(Number(id)),
    refetchInterval: 15_000,
  });
  const [hint, setHint] = useState(true);

  useEffect(() => {
    const timer = setTimeout(() => setHint(false), 4000);
    return () => clearTimeout(timer);
  }, []);

  if (!quiz) return <div className="min-h-screen" style={{ background: '#0d1b3d' }} />;

  return (
    <div className="relative">
      <Screen quiz={quiz} />
      <Link
        to={`/exam-lab/display?quiz=${quiz.id}`}
        onClick={() => void document.exitFullscreen?.().catch(() => undefined)}
        className={`absolute top-4 left-4 rounded-md px-3 py-1.5 text-sm text-white transition-opacity hover:no-underline focus:opacity-100 ${hint ? 'opacity-80' : 'opacity-0 hover:opacity-80'}`}
        style={{ background: 'rgba(255,255,255,.12)' }}
      >
        Back to Exam lab
      </Link>
    </div>
  );
}
