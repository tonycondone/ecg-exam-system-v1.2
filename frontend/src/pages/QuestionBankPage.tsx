import { useMemo, useState } from 'react';
import { keepPreviousData, useQuery } from '@tanstack/react-query';
import { listQuestions } from '@/api/questions';
import { useJobRoles, useSubjects } from '@/features/taxonomy/useTaxonomy';
import { useAuth } from '@/hooks/useAuth';
import { PageHeader } from '@/components/PageHeader';
import { Pager } from '@/components/Pager';
import { Table } from '@/components/Table';
import type { TableColumn } from '@/components/Table';
import { Badge } from '@/components/Badge';
import { usePagination } from '@/hooks/usePagination';
import { debounce } from '@/utils/debounce';
import { inputClassName } from '@/utils/ui';
import { oneLineClassName } from '@/utils/questionColumns';
import type { DifficultyLevel, Question } from '@/types';

const DIFFICULTY_OPTIONS: (DifficultyLevel | 'all')[] = ['all', 'easy', 'medium', 'hard'];

export function QuestionBankPage() {
  const { user } = useAuth();
  const [search, setSearch] = useState('');
  const [debouncedSearch, setDebouncedSearch] = useState('');
  const [difficulty, setDifficulty] = useState<DifficultyLevel | 'all'>('all');
  const [jobRoleId, setJobRoleId] = useState('');
  const [subjectId, setSubjectId] = useState('');
  const { data: jobRoles = [] } = useJobRoles(user?.directorate_id);
  const { data: subjects = [] } = useSubjects(jobRoleId === '' ? null : Number(jobRoleId));

  // One debouncer per component instance (useMemo), not per render — the
  // previous module-body call recreated it on every keystroke so typing
  // reset the timer before it ever fired.
  const applySearch = useMemo(
    () => debounce(setDebouncedSearch, 300),
    [],
  );

  const { listRef, page, setPage, pageSize } = usePagination({
    rowHeight: 56,
    resetOn: [debouncedSearch, difficulty, jobRoleId, subjectId],
  });

  // Every filter is applied on the server, so it covers the whole bank, not
  // just the rows already loaded.
  const { data, isLoading } = useQuery({
    queryKey: ['question-bank', debouncedSearch, difficulty, jobRoleId, subjectId, page, pageSize],
    queryFn: () =>
      listQuestions({
        status: 'approved',
        search: debouncedSearch || undefined,
        difficulty: difficulty === 'all' ? undefined : difficulty,
        job_role_id: jobRoleId === '' ? undefined : Number(jobRoleId),
        subject_id: subjectId === '' ? undefined : Number(subjectId),
        page,
        per_page: pageSize,
      }),
    placeholderData: keepPreviousData,
  });

  const columns: TableColumn<Question>[] = [
    {
      key: 'question_text',
      header: 'Question',
      className: 'min-w-48 max-w-xl',
      render: (row) => (
        <span className="line-clamp-2" title={row.question_text ?? undefined}>
          {row.question_text ?? '—'}
        </span>
      ),
    },
    { key: 'subject', header: 'Subject', className: oneLineClassName, render: (row) => row.subject?.name ?? row.subject_id },
    { key: 'job_role', header: 'Job role', className: oneLineClassName, render: (row) => row.job_role?.name ?? row.job_role_id },
    {
      key: 'difficulty',
      header: 'Difficulty',
      render: (row) => <Badge tone="blue">{row.difficulty ?? '—'}</Badge>,
    },
  ];

  return (
    <div>
      <PageHeader title="Question bank" />

      <div className="mb-4 flex flex-wrap gap-3">
        <input
          type="search"
          placeholder="Search approved questions…"
          aria-label="Search approved questions"
          value={search}
          onChange={(event) => {
            setSearch(event.target.value);
            applySearch(event.target.value);
          }}
          className={`w-64 ${inputClassName}`}
        />
        <select
          value={jobRoleId}
          aria-label="Job role"
          onChange={(event) => {
            setJobRoleId(event.target.value);
            setSubjectId('');
          }}
          className={inputClassName}
        >
          <option value="">All job roles</option>
          {jobRoles.map((role) => (
            <option key={role.id} value={role.id}>
              {role.name}
            </option>
          ))}
        </select>
        <select
          value={subjectId}
          aria-label="Subject"
          disabled={jobRoleId === ''}
          onChange={(event) => setSubjectId(event.target.value)}
          className={inputClassName}
        >
          <option value="">All subjects</option>
          {subjects.map((subject) => (
            <option key={subject.id} value={subject.id}>
              {subject.name}
            </option>
          ))}
        </select>
        <select
          value={difficulty}
          aria-label="Difficulty"
          onChange={(event) => setDifficulty(event.target.value as DifficultyLevel | 'all')}
          className={inputClassName}
        >
          {DIFFICULTY_OPTIONS.map((option) => (
            <option key={option} value={option}>
              {option === 'all' ? 'All difficulties' : option}
            </option>
          ))}
        </select>
      </div>

      <div ref={listRef}>
        <Table
          columns={columns}
          data={data?.data ?? []}
          rowKey={(row) => row.id}
          isLoading={isLoading}
          emptyMessage="No approved questions match your filters."
        />
        <Pager page={page} pageSize={pageSize} total={data?.meta.total ?? 0} onPage={setPage} noun="questions" />
      </div>
    </div>
  );
}

export default QuestionBankPage;
