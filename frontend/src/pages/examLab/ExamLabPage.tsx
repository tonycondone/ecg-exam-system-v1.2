import { useState } from 'react';
import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Link } from 'react-router-dom';
import { getExamLab, listQuizzes, showNewCode } from '@/api/quizzes';
import { Badge } from '@/components/Badge';
import { Button } from '@/components/Button';
import { Icon } from '@/components/Icon';
import { Pager } from '@/components/Pager';
import { Table } from '@/components/Table';
import type { TableColumn } from '@/components/Table';
import { CodeDialog } from '@/features/quizzes/TestDayDialogs';
import { LabHeader, LinkTabs, ListFilters, OfTotal } from '@/features/examLab/labUi';
import { clock, dayAndTime, todayLabel, untilLabel } from '@/features/examLab/labFormat';
import { usePagination } from '@/hooks/usePagination';
import { inputClassName } from '@/utils/ui';
import type { ApiError, ExamLabSummary, Quiz, QuizListStatus } from '@/types';

export type LabView = 'open' | 'upcoming' | 'completed';

const STATUS: Record<LabView, QuizListStatus> = {
  open: 'open',
  upcoming: 'scheduled',
  completed: 'closed_today',
};

/** Within this many minutes of closing, an open quiz shows "Closes in N min". */
const CLOSING_SOON_MINUTES = 30;

const quizName = (quiz: Quiz) => (
  <div className="min-w-0">
    <Link className="font-medium text-brand-700 hover:underline" to={`/exam-lab/quiz/${quiz.id}`}>
      {quiz.title}
    </Link>
  </div>
);
const directorate = (quiz: Quiz) => quiz.directorate?.name ?? '—';
const numeric = 'text-right tabular-nums whitespace-nowrap';

function columnsFor(view: LabView): TableColumn<Quiz>[] {
  if (view === 'open') {
    return [
      { key: 'quiz', header: 'Quiz', render: quizName },
      { key: 'directorate', header: 'Directorate', className: 'min-w-44', render: directorate },
      {
        key: 'sitting',
        header: 'Sitting',
        className: numeric,
        render: (q) => Math.max(0, (q.results?.started ?? 0) - (q.results?.submitted ?? 0)),
      },
      {
        key: 'submitted',
        header: 'Submitted',
        className: numeric,
        render: (q) => q.results?.submitted ?? 0,
      },
      {
        key: 'waiting',
        header: 'Not started',
        className: numeric,
        render: (q) => (
          <>
            <OfTotal
              value={(q.candidates_count ?? 0) - (q.results?.started ?? 0)}
              total={q.candidates_count ?? 0}
            />
            {(q.blocked_count ?? 0) > 0 && (
              <p className="text-xs text-red-700">{q.blocked_count} blocked</p>
            )}
          </>
        ),
      },
      {
        key: 'closes',
        header: 'Closes',
        className: 'whitespace-nowrap',
        render: (q) => clock(q.closes_at),
      },
      {
        key: 'status',
        header: 'Status',
        className: 'whitespace-nowrap',
        render: (q) =>
          new Date(q.closes_at).getTime() - Date.now() <= CLOSING_SOON_MINUTES * 60_000 ? (
            <Badge tone="yellow">{`Closes in ${untilLabel(q.closes_at)}`}</Badge>
          ) : (
            <Badge tone="green">Open now</Badge>
          ),
      },
    ];
  }
  if (view === 'upcoming') {
    return [
      { key: 'quiz', header: 'Quiz', render: quizName },
      { key: 'directorate', header: 'Directorate', className: 'min-w-44', render: directorate },
      {
        key: 'opens',
        header: 'Opens',
        className: 'whitespace-nowrap',
        render: (q) => (
          <>
            <p>{dayAndTime(q.opens_at)}</p>
            <p className="text-xs text-gray-500">in {untilLabel(q.opens_at)}</p>
          </>
        ),
      },
      {
        key: 'candidates',
        header: 'Candidates',
        className: numeric,
        render: (q) => q.candidates_count ?? 0,
      },
      {
        key: 'codes',
        header: 'Code emails',
        className: 'whitespace-nowrap',
        render: (q) =>
          (q.candidates_count ?? 0) === 0 ? (
            <span className="text-gray-400">No candidates yet</span>
          ) : (q.codes_to_send ?? 0) > 0 ? (
            <Badge tone="gray">{`${q.codes_to_send} not sent`}</Badge>
          ) : (q.codes_sending ?? 0) > 0 ? (
            <Badge tone="blue">Sending</Badge>
          ) : (
            <Badge tone="green">All sent</Badge>
          ),
      },
    ];
  }
  return [
    {
      key: 'quiz',
      header: 'Quiz',
      render: (q) => (
        <Link className="font-medium text-brand-700 hover:underline" to={`/exam-lab/quiz/${q.id}`}>
          {q.title}
        </Link>
      ),
    },
    { key: 'directorate', header: 'Directorate', className: 'min-w-44', render: directorate },
    {
      key: 'report',
      header: 'Session report',
      className: 'text-right whitespace-nowrap',
      render: (q) => (
        <Link to={`/exam-lab/reports/${q.id}`}>
          <Button variant="secondary" className="px-3 py-1">
            Open report
          </Button>
        </Link>
      ),
    },
  ];
}

const EMPTY: Record<LabView, string> = {
  open: 'No quizzes are open right now.',
  upcoming: 'No quizzes are coming up.',
  completed: 'No quizzes have closed today. Older ones are in All quizzes, Completed.',
};

/** Someone blocked by wrong codes in an open quiz: show them a new code from here. */
function BlockedAlert({ blocked }: { blocked: ExamLabSummary['blocked'] }) {
  const queryClient = useQueryClient();
  const [shown, setShown] = useState<{ name: string; code: string } | null>(null);
  const newCode = useMutation({
    mutationFn: (row: ExamLabSummary['blocked'][number]) =>
      showNewCode(row.quiz_id, row.invitation_id),
    onSuccess: (code, row) => {
      setShown({ name: row.name, code });
      void queryClient.invalidateQueries({ queryKey: ['exam-lab'] });
      void queryClient.invalidateQueries({ queryKey: ['quizzes'] });
    },
  });

  if (blocked.length === 0 && !shown) return null;

  return (
    <div className="mb-5 space-y-2">
      {blocked.map((row) => (
        <div
          key={row.invitation_id}
          className="flex flex-wrap items-center gap-3 rounded-md border border-red-200 bg-red-50 px-4 py-3"
          role="alert"
        >
          <span className="text-red-700">
            <Icon name="warn" size={18} />
          </span>
          <p className="min-w-60 flex-1 text-sm text-red-800">
            <span className="font-medium">{row.name} is blocked</span> after 5 wrong codes in{' '}
            {row.quiz_title}.
          </p>
          <Button
            variant="secondary"
            className="px-3 py-1"
            isLoading={newCode.isPending && newCode.variables?.invitation_id === row.invitation_id}
            onClick={() => {
              if (
                window.confirm(
                  `Make a new code for ${row.name} to read out? Their current code stops working.`,
                )
              )
                newCode.mutate(row);
            }}
          >
            Show new code
          </Button>
        </div>
      ))}
      {newCode.isError && (
        <p className="text-sm text-red-700" role="alert">
          {(newCode.error as unknown as ApiError).message}
        </p>
      )}
      {shown && <CodeDialog name={shown.name} code={shown.code} onClose={() => setShown(null)} />}
    </div>
  );
}

/**
 * The invigilator's Exam lab: quizzes open now, coming up, and closed today,
 * with anyone blocked by wrong codes at the top. Refreshes every 15 seconds.
 */
export function ExamLabPage({ view }: { view: LabView }) {
  const [search, setSearch] = useState('');
  const [directorateId, setDirectorateId] = useState('');
  const { listRef, page, setPage, pageSize } = usePagination({
    rowHeight: 62,
    resetOn: [view, search, directorateId],
  });

  const { data: lab } = useQuery({
    queryKey: ['exam-lab'],
    queryFn: getExamLab,
    refetchInterval: 15_000,
  });
  const {
    data: quizzes,
    isLoading,
    dataUpdatedAt,
  } = useQuery({
    queryKey: ['quizzes', 'lab', view, page, pageSize, search, directorateId],
    queryFn: () =>
      listQuizzes({
        status: STATUS[view],
        page,
        per_page: pageSize,
        search: search || undefined,
        directorate_id: directorateId ? Number(directorateId) : undefined,
      }),
    placeholderData: keepPreviousData,
    refetchInterval: 15_000,
  });

  const counts = lab?.counts;
  const total = quizzes?.meta.total ?? 0;

  return (
    <div className="mx-auto max-w-6xl">
      <LabHeader
        title="Exam lab"
        subtitle={`${todayLabel()}. ${
          view === 'completed'
            ? 'Completed shows quizzes that closed today; older ones are in All quizzes.'
            : `Updated ${dataUpdatedAt ? clock(new Date(dataUpdatedAt).toISOString()) : '—'}, refreshes every 15 seconds.`
        }`}
        actions={
          <>
            <Link to="/exam-lab/display">
              <Button variant="secondary">Room display</Button>
            </Link>
            <Link to="/exam-lab/attendance">
              <Button variant="secondary">Attendance sheet</Button>
            </Link>
          </>
        }
      />

      {view === 'open' && lab && <BlockedAlert blocked={lab.blocked} />}

      <section className="rounded-lg border border-gray-200 bg-white p-5">
        <LinkTabs
          tabs={[
            { to: '/exam-lab/open', label: `Open (${counts?.open ?? 0})`, active: view === 'open' },
            {
              to: '/exam-lab/upcoming',
              label: `Upcoming (${counts?.scheduled ?? 0})`,
              active: view === 'upcoming',
            },
            {
              to: '/exam-lab/completed',
              label: `Completed (${counts?.closed_today ?? 0})`,
              active: view === 'completed',
            },
          ]}
        />
        <ListFilters
          search={search}
          onSearch={setSearch}
          placeholder="Search by quiz name"
          count={total === 1 ? '1 quiz' : `${total} quizzes`}
        >
          <select
            className={inputClassName}
            aria-label="Directorate"
            value={directorateId}
            onChange={(event) => setDirectorateId(event.target.value)}
          >
            <option value="">All directorates</option>
            {lab?.directorates.map((d) => (
              <option key={d.id} value={d.id}>
                {d.name}
              </option>
            ))}
          </select>
        </ListFilters>
        <div ref={listRef}>
          <Table
            columns={columnsFor(view)}
            data={quizzes?.data ?? []}
            rowKey={(row) => row.id}
            isLoading={isLoading}
            emptyMessage={
              search || directorateId
                ? 'No quizzes match. Clear the search or choose All directorates.'
                : EMPTY[view]
            }
          />
          <Pager page={page} pageSize={pageSize} total={total} onPage={setPage} noun="quizzes" />
        </div>
      </section>
    </div>
  );
}
