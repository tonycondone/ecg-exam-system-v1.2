import { useState } from 'react';
import type { ReactNode } from 'react';
import { keepPreviousData, useMutation, useQuery } from '@tanstack/react-query';
import { Link, useParams } from 'react-router-dom';
import {
  downloadAttendance,
  downloadResults,
  getExamLab,
  getSessionReport,
  listQuizzes,
} from '@/api/quizzes';
import { Button } from '@/components/Button';
import { Pager } from '@/components/Pager';
import { Spinner } from '@/components/Spinner';
import { Table } from '@/components/Table';
import type { TableColumn } from '@/components/Table';
import { LabHeader, ListFilters, OfTotal, Stats } from '@/features/examLab/labUi';
import { clock } from '@/features/examLab/labFormat';
import { usePagination } from '@/hooks/usePagination';
import { formatDate } from '@/utils/formatDate';
import { inputClassName } from '@/utils/ui';
import type { ApiError, Quiz, SessionReport } from '@/types';

const numeric = 'text-right tabular-nums whitespace-nowrap';

/** Every closed quiz, each with its session report. */
export function SessionReportsPage() {
  const [search, setSearch] = useState('');
  const [directorateId, setDirectorateId] = useState('');
  const [days, setDays] = useState('30');
  const { listRef, page, setPage, pageSize } = usePagination({
    rowHeight: 62,
    resetOn: [search, directorateId, days],
  });

  const { data: lab } = useQuery({ queryKey: ['exam-lab'], queryFn: getExamLab });
  const { data: quizzes, isLoading } = useQuery({
    queryKey: ['quizzes', 'reports', page, pageSize, search, directorateId, days],
    queryFn: () =>
      listQuizzes({
        status: 'closed',
        page,
        per_page: pageSize,
        search: search || undefined,
        directorate_id: directorateId ? Number(directorateId) : undefined,
        closed_days: days ? Number(days) : undefined,
      }),
    placeholderData: keepPreviousData,
  });

  const columns: TableColumn<Quiz>[] = [
    {
      key: 'quiz',
      header: 'Quiz',
      render: (q) => (
        <div className="min-w-0">
          <Link
            className="font-medium text-brand-700 hover:underline"
            to={`/exam-lab/reports/${q.id}`}
          >
            {q.title}
          </Link>
        </div>
      ),
    },
    {
      key: 'directorate',
      header: 'Directorate',
      className: 'min-w-44',
      render: (q) => q.directorate?.name ?? '—',
    },
    {
      key: 'date',
      header: 'Date',
      className: 'whitespace-nowrap',
      render: (q) => formatDate(q.closes_at),
    },
    {
      key: 'present',
      header: 'Present',
      className: numeric,
      render: (q) => <OfTotal value={q.results?.started ?? 0} total={q.candidates_count ?? 0} />,
    },
    { key: 'notes', header: 'Notes', className: numeric, render: (q) => q.notes_count ?? 0 },
    {
      key: 'open',
      header: '',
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
  const total = quizzes?.meta.total ?? 0;

  return (
    <div className="mx-auto max-w-6xl">
      <LabHeader title="Session reports" subtitle="One report per quiz sitting, for HR." />
      <section className="rounded-lg border border-gray-200 bg-white p-5">
        <ListFilters
          search={search}
          onSearch={setSearch}
          placeholder="Search by quiz name"
          count={total === 1 ? '1 report' : `${total} reports`}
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
          <select
            className={inputClassName}
            aria-label="Closed"
            value={days}
            onChange={(e) => setDays(e.target.value)}
          >
            <option value="30">Last 30 days</option>
            <option value="90">Last 90 days</option>
            <option value="">Any time</option>
          </select>
        </ListFilters>
        <div ref={listRef}>
          <Table
            columns={columns}
            data={quizzes?.data ?? []}
            rowKey={(row) => row.id}
            isLoading={isLoading}
            emptyMessage="No quizzes closed in this period."
          />
          <Pager page={page} pageSize={pageSize} total={total} onPage={setPage} noun="reports" />
        </div>
      </section>
    </div>
  );
}

const Detail = ({ label, children }: { label: string; children: ReactNode }) => (
  <div>
    <dt className="text-xs text-gray-500">{label}</dt>
    <dd className="text-sm text-gray-900">{children}</dd>
  </div>
);

const percent = (value: number | null) =>
  value === null ? '—' : `${Number.isInteger(value) ? value : value.toFixed(1)}%`;
const plural = (n: number, one: string, many = `${one}s`) => `${n} ${n === 1 ? one : many}`;

function extraTimeLabel(actions: SessionReport['actions']): string {
  const parts = [];
  if (actions.extra_time_candidates > 0)
    parts.push(
      `${plural(actions.extra_time_candidates, 'candidate')}, ${actions.extra_time_minutes} min in all`,
    );
  if (actions.extra_time_everyone > 0)
    parts.push(`everyone ${plural(actions.extra_time_everyone, 'time')}`);
  return parts.length > 0 ? parts.join('; ') : 'None';
}

/** One sitting for HR: attendance, results, what the invigilator did and their notes. Prints as a PDF. */
export function SessionReportPage() {
  const { id } = useParams();
  const quizId = Number(id);
  const {
    data: report,
    isLoading,
    error,
  } = useQuery({
    queryKey: ['quizzes', quizId, 'report'],
    queryFn: () => getSessionReport(quizId),
  });
  const results = useMutation({ mutationFn: () => downloadResults(quizId) });
  const attendance = useMutation({ mutationFn: () => downloadAttendance(quizId) });

  if (isLoading) return <Spinner label="Loading the report…" />;
  if (error || !report) {
    return (
      <p className="text-sm text-red-600" role="alert">
        {(error as unknown as ApiError)?.message ?? 'This report could not be found.'}
      </p>
    );
  }

  const { quiz, actions } = report;
  const card = 'mb-6 rounded-lg border border-gray-200 bg-white p-5';

  return (
    <div className="mx-auto max-w-4xl">
      <LabHeader
        title="Session report"
        subtitle={quiz.title}
        actions={
          <div className="no-print flex flex-wrap gap-2">
            <Button
              variant="secondary"
              isLoading={attendance.isPending}
              onClick={() => attendance.mutate()}
            >
              Attendance (Excel)
            </Button>
            <Button
              variant="secondary"
              isLoading={results.isPending}
              onClick={() => results.mutate()}
            >
              Results (Excel)
            </Button>
            <Button onClick={() => window.print()}>Print or save as PDF</Button>
          </div>
        }
      />
      {quiz.status !== 'closed' && (
        <p className="mb-4 rounded-md bg-blue-50 px-3 py-2 text-sm text-blue-800">
          This quiz is still {quiz.status === 'open' ? 'open' : 'to come'}, so the figures can still
          change.
        </p>
      )}

      <section className={card}>
        <dl className="grid gap-4 sm:grid-cols-3">
          <Detail label="Directorate">{quiz.directorate ?? '—'}</Detail>
          <Detail label="Date">
            {new Date(quiz.opens_at).toLocaleDateString('en-GB', {
              weekday: 'long',
              day: 'numeric',
              month: 'long',
              year: 'numeric',
            })}
          </Detail>
          <Detail label="Time">
            {clock(quiz.opens_at)} to {clock(quiz.closes_at)}
          </Detail>
          <Detail label={report.invigilators.length === 1 ? 'Invigilator' : 'Invigilators'}>
            {report.invigilators.length > 0 ? report.invigilators.join(', ') : '—'}
          </Detail>
          <Detail label="Pass mark">{quiz.pass_mark_percent}%</Detail>
          <Detail label="Time allowed">{quiz.duration_minutes} minutes</Detail>
        </dl>
      </section>

      <section className={card}>
        <h2 className="mb-3 text-lg font-semibold text-gray-900">Attendance and results</h2>
        <Stats
          items={[
            { label: 'Invited', value: report.attendance.invited },
            { label: 'Present', value: report.attendance.present },
            { label: 'Absent', value: report.attendance.absent },
            {
              label: 'Passed',
              value: report.results.passed,
              of: report.results.submitted,
              tone: 'green',
            },
          ]}
        />
        <dl className="grid grid-cols-2 gap-4 sm:grid-cols-4">
          <Detail label="Highest score">{percent(report.results.highest)}</Detail>
          <Detail label="Average score">{percent(report.results.average)}</Detail>
          <Detail label="Lowest score">{percent(report.results.lowest)}</Detail>
          <Detail label="Time ran out">{plural(report.results.time_ran_out, 'candidate')}</Detail>
        </dl>
      </section>

      <section className={card}>
        <h2 className="mb-3 text-lg font-semibold text-gray-900">Invigilator actions</h2>
        <dl className="grid grid-cols-2 gap-4 sm:grid-cols-4">
          <Detail label="Extra time">{extraTimeLabel(actions)}</Detail>
          <Detail label="New codes shown">{actions.codes_shown}</Detail>
          <Detail label="Attempts reopened">
            {actions.reopened > 0 ? actions.reopened : 'None'}
          </Detail>
          <Detail label="Closing time">
            {actions.extended_minutes > 0
              ? `Extended by ${actions.extended_minutes} min`
              : 'Not extended'}
          </Detail>
        </dl>
      </section>

      <section className={card}>
        <h2 className="mb-3 text-lg font-semibold text-gray-900">Notes</h2>
        <Table
          columns={[
            {
              key: 'time',
              header: 'Time',
              className: 'whitespace-nowrap',
              render: (n) => clock(n.created_at),
            },
            {
              key: 'candidate',
              header: 'Candidate',
              className: 'whitespace-nowrap',
              render: (n) => n.candidate,
            },
            {
              key: 'note',
              header: 'Note',
              render: (n) => <span className="whitespace-pre-line">{n.body}</span>,
            },
          ]}
          data={report.notes}
          rowKey={(n) => n.id}
          emptyMessage="No notes were written."
        />
        <div className="mt-10 grid grid-cols-2 gap-10 text-xs text-gray-500">
          <p className="border-t border-gray-400 pt-1.5">Invigilator signature</p>
          <p className="border-t border-gray-400 pt-1.5">Received by HR</p>
        </div>
      </section>
      {[results, attendance].map(
        (m, i) =>
          m.isError && (
            <p key={i} className="text-sm text-red-700" role="alert">
              {(m.error as unknown as ApiError).message}
            </p>
          ),
      )}
    </div>
  );
}
