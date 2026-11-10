import { useMemo, useState } from 'react';
import { useMutation, useQuery } from '@tanstack/react-query';
import { useSearchParams } from 'react-router-dom';
import { downloadAttendance, getAttendance, listQuizzes } from '@/api/quizzes';
import { Button } from '@/components/Button';
import { Pager } from '@/components/Pager';
import { Table } from '@/components/Table';
import type { TableColumn } from '@/components/Table';
import { LabHeader, ListFilters, Stats } from '@/features/examLab/labUi';
import { clock } from '@/features/examLab/labFormat';
import { usePagination } from '@/hooks/usePagination';
import { formatDate } from '@/utils/formatDate';
import { inputClassName } from '@/utils/ui';
import type { ApiError, Attendance, Quiz } from '@/types';

type Row = Attendance['candidates'][number];

const columns: TableColumn<Row>[] = [
  {
    key: 'candidate',
    header: 'Candidate',
    render: (row) => (
      <div className="min-w-0">
        <p className="font-medium whitespace-nowrap text-gray-900">{row.name}</p>
        <p className="text-xs whitespace-nowrap text-gray-500">{row.email}</p>
      </div>
    ),
  },
  {
    key: 'staff',
    header: 'Staff ID',
    className: 'whitespace-nowrap',
    render: (row) => row.staff_id ?? '—',
  },
  {
    key: 'attendance',
    header: 'Attendance',
    className: 'whitespace-nowrap',
    render: (row) =>
      row.present ? (
        <>
          <p className="text-gray-900">Present</p>
          {row.started_at && (
            <p className="text-xs text-gray-500">Started {clock(row.started_at)}</p>
          )}
        </>
      ) : (
        <p className="text-gray-900">Absent</p>
      ),
  },
];

const label = (quiz: Quiz) => `${quiz.title}, ${formatDate(quiz.opens_at)}`;

/**
 * Who was invited and who came, filled in by the system: Present means the
 * candidate started the quiz. Downloads as Excel.
 */
export function AttendancePage() {
  const [params, setParams] = useSearchParams();
  const [search, setSearch] = useState('');
  const [show, setShow] = useState<'' | 'present' | 'absent'>('');
  const chosenParam = params.get('quiz');
  const { listRef, page, setPage, pageSize } = usePagination({
    rowHeight: 62,
    resetOn: [chosenParam, search, show],
  });

  // Quizzes that can have attendance: open now, then closed (latest first).
  const { data: open } = useQuery({
    queryKey: ['quizzes', 'attendance-open'],
    queryFn: () => listQuizzes({ status: 'open', per_page: 50 }),
  });
  const { data: closed } = useQuery({
    queryKey: ['quizzes', 'attendance-closed'],
    queryFn: () => listQuizzes({ status: 'closed', per_page: 50 }),
  });
  const quizzes = useMemo(() => [...(open?.data ?? []), ...(closed?.data ?? [])], [open, closed]);

  const chosen = Number(params.get('quiz')) || quizzes[0]?.id;
  const quiz = quizzes.find((q) => q.id === chosen);

  const { data: attendance, isLoading } = useQuery({
    queryKey: ['quizzes', chosen, 'attendance'],
    queryFn: () => getAttendance(chosen!),
    enabled: !!chosen,
    refetchInterval: quiz?.status === 'open' ? 15_000 : false,
  });
  const download = useMutation({ mutationFn: () => downloadAttendance(chosen!) });

  const rows = (attendance?.candidates ?? []).filter((row) => {
    if (show === 'present' && !row.present) return false;
    if (show === 'absent' && row.present) return false;
    const needle = search.toLowerCase();
    return (
      !needle ||
      [row.name, row.email, row.staff_id ?? ''].some((value) =>
        value.toLowerCase().includes(needle),
      )
    );
  });
  const pageRows = rows.slice((page - 1) * pageSize, page * pageSize);

  return (
    <div className="mx-auto max-w-4xl">
      <LabHeader
        title="Attendance sheet"
        subtitle="Present means the candidate started the quiz. Filled in by the system."
        actions={
          <Button
            disabled={!chosen}
            isLoading={download.isPending}
            onClick={() => download.mutate()}
          >
            Download Excel
          </Button>
        }
      />
      {download.isError && (
        <p className="mb-4 text-sm text-red-700" role="alert">
          {(download.error as unknown as ApiError).message}
        </p>
      )}

      <section className="mb-6 rounded-lg border border-gray-200 bg-white p-5">
        {quizzes.length === 0 ? (
          <p className="text-sm text-gray-500">
            No quiz has opened yet, so there is no attendance to show.
          </p>
        ) : (
          <div className="flex flex-wrap items-center gap-3">
            <select
              className={`w-full sm:w-auto sm:min-w-80 ${inputClassName}`}
              aria-label="Quiz"
              value={chosen ?? ''}
              onChange={(event) => setParams({ quiz: event.target.value })}
            >
              {quizzes.map((q) => (
                <option key={q.id} value={q.id}>
                  {label(q)}
                </option>
              ))}
            </select>
            {quiz && (
              <span className="text-sm text-gray-500">
                {quiz.directorate?.name ?? ''}.{' '}
                {quiz.status === 'open'
                  ? `Open until ${clock(quiz.closes_at)}.`
                  : `Closed ${clock(quiz.closes_at)}.`}
              </span>
            )}
          </div>
        )}
      </section>

      {chosen && (
        <section className="rounded-lg border border-gray-200 bg-white p-5">
          {attendance && (
            <Stats
              items={[
                { label: 'Invited', value: attendance.summary.invited },
                { label: 'Present', value: attendance.summary.present },
                { label: 'Absent', value: attendance.summary.absent },
              ]}
            />
          )}
          <ListFilters
            search={search}
            onSearch={setSearch}
            placeholder="Search name, email or staff ID"
            count={`${rows.length} ${rows.length === 1 ? 'candidate' : 'candidates'}`}
          >
            <select
              className={inputClassName}
              aria-label="Show"
              value={show}
              onChange={(e) => setShow(e.target.value as typeof show)}
            >
              <option value="">Everyone</option>
              <option value="present">Present</option>
              <option value="absent">Absent</option>
            </select>
          </ListFilters>
          <div ref={listRef}>
            <Table
              columns={columns}
              data={pageRows}
              rowKey={(row) => row.id}
              isLoading={isLoading}
              emptyMessage={
                search || show ? 'No candidates match.' : 'No candidates were added to this quiz.'
              }
            />
            <Pager
              page={page}
              pageSize={pageSize}
              total={rows.length}
              onPage={setPage}
              noun="candidates"
            />
          </div>
        </section>
      )}
    </div>
  );
}
