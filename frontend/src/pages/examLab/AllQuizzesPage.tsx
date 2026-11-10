import { useState } from 'react';
import { keepPreviousData, useQuery } from '@tanstack/react-query';
import { Link } from 'react-router-dom';
import { getExamLab, listQuizzes } from '@/api/quizzes';
import { Badge } from '@/components/Badge';
import { Button } from '@/components/Button';
import { Pager } from '@/components/Pager';
import { Table } from '@/components/Table';
import type { TableColumn } from '@/components/Table';
import { LabHeader, ListFilters } from '@/features/examLab/labUi';
import { usePagination } from '@/hooks/usePagination';
import { formatDateTime } from '@/utils/formatDate';
import { inputClassName } from '@/utils/ui';
import type { Quiz, QuizListStatus, QuizStatus } from '@/types';

const STATUS_BADGE: Record<QuizStatus, { label: string; tone: 'blue' | 'gray' | 'green' }> = {
  scheduled: { label: 'Scheduled', tone: 'blue' },
  open: { label: 'Open now', tone: 'green' },
  closed: { label: 'Closed', tone: 'gray' },
};

const PERIODS: [string, string][] = [
  ['30', 'Last 30 days'],
  ['90', 'Last 90 days'],
  ['', 'Any time'],
];

const numeric = 'text-right tabular-nums whitespace-nowrap';

const quizName = (quiz: Quiz) => (
  <Link className="font-medium text-brand-700 hover:underline" to={`/quizzes/${quiz.id}`}>
    {quiz.title}
  </Link>
);

/**
 * Invigilators' All quizzes: every quiz in every directorate, or only the
 * completed ones (the full history, with session reports).
 */
export function AllQuizzesPage({ completed = false }: { completed?: boolean }) {
  const [search, setSearch] = useState('');
  const [directorateId, setDirectorateId] = useState('');
  const [status, setStatus] = useState<QuizListStatus>('');
  const [days, setDays] = useState('30');
  const { listRef, page, setPage, pageSize } = usePagination({
    rowHeight: 62,
    resetOn: [completed, search, directorateId, status, days],
  });

  const { data: lab } = useQuery({ queryKey: ['exam-lab'], queryFn: getExamLab });
  const { data: quizzes, isLoading } = useQuery({
    queryKey: ['quizzes', 'all', completed, page, pageSize, search, directorateId, status, days],
    queryFn: () =>
      listQuizzes({
        page,
        per_page: pageSize,
        search: search || undefined,
        directorate_id: directorateId ? Number(directorateId) : undefined,
        status: completed ? 'closed' : status,
        closed_days: completed && days ? Number(days) : undefined,
      }),
    placeholderData: keepPreviousData,
  });

  const columns: TableColumn<Quiz>[] = completed
    ? [
        { key: 'quiz', header: 'Quiz', render: quizName },
        {
          key: 'directorate',
          header: 'Directorate',
          className: 'min-w-44',
          render: (q) => q.directorate?.name ?? '—',
        },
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
      ]
    : [
        { key: 'quiz', header: 'Quiz', render: quizName },
        {
          key: 'directorate',
          header: 'Directorate',
          className: 'min-w-44',
          render: (q) => q.directorate?.name ?? '—',
        },
        {
          key: 'opens',
          header: 'Opens',
          className: 'whitespace-nowrap',
          render: (q) => formatDateTime(q.opens_at),
        },
        {
          key: 'candidates',
          header: 'Candidates',
          className: numeric,
          render: (q) => q.candidates_count ?? 0,
        },
        {
          key: 'status',
          header: 'Status',
          className: 'whitespace-nowrap',
          render: (q) => (
            <Badge tone={STATUS_BADGE[q.status].tone}>{STATUS_BADGE[q.status].label}</Badge>
          ),
        },
      ];

  const total = quizzes?.meta.total ?? 0;

  return (
    <div className="mx-auto max-w-6xl">
      <LabHeader
        title={completed ? 'Completed quizzes' : 'All quizzes'}
        subtitle={
          completed
            ? 'Quizzes that have closed, with their results and session reports.'
            : 'Every quiz in every directorate.'
        }
      />
      <section className="rounded-lg border border-gray-200 bg-white p-5">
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
            onChange={(e) => setDirectorateId(e.target.value)}
          >
            <option value="">All directorates</option>
            {lab?.directorates.map((d) => (
              <option key={d.id} value={d.id}>
                {d.name}
              </option>
            ))}
          </select>
          {completed ? (
            <select
              className={inputClassName}
              aria-label="Closed"
              value={days}
              onChange={(e) => setDays(e.target.value)}
            >
              {PERIODS.map(([value, label]) => (
                <option key={value} value={value}>
                  {label}
                </option>
              ))}
            </select>
          ) : (
            <select
              className={inputClassName}
              aria-label="Status"
              value={status}
              onChange={(e) => setStatus(e.target.value as QuizListStatus)}
            >
              <option value="">Any status</option>
              <option value="open">Open now</option>
              <option value="scheduled">Scheduled</option>
              <option value="closed">Closed</option>
            </select>
          )}
        </ListFilters>
        <div ref={listRef}>
          <Table
            columns={columns}
            data={quizzes?.data ?? []}
            rowKey={(row) => row.id}
            isLoading={isLoading}
            emptyMessage={completed ? 'No quizzes closed in this period.' : 'No quizzes match.'}
          />
          <Pager page={page} pageSize={pageSize} total={total} onPage={setPage} noun="quizzes" />
        </div>
      </section>
    </div>
  );
}
