import { useMemo, useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import { listQuestions } from '@/api/questions';
import { PageHeader } from '@/components/PageHeader';
import { Table } from '@/components/Table';
import type { TableColumn } from '@/components/Table';
import { Badge } from '@/components/Badge';
import { debounce } from '@/utils/debounce';
import { inputClassName } from '@/utils/ui';
import type { DifficultyLevel, Question } from '@/types';

const DIFFICULTY_OPTIONS: (DifficultyLevel | 'all')[] = ['all', 'easy', 'medium', 'hard'];

export function QuestionBankPage() {
  const [search, setSearch] = useState('');
  const [debouncedSearch, setDebouncedSearch] = useState('');
  const [difficulty, setDifficulty] = useState<DifficultyLevel | 'all'>('all');

  // One debouncer per component instance (useMemo), not per render — the
  // previous module-body call recreated it on every keystroke so typing
  // reset the timer before it ever fired.
  const applySearch = useMemo(
    () => debounce(setDebouncedSearch, 300),
    [],
  );

  const { data, isLoading } = useQuery({
    queryKey: ['question-bank', debouncedSearch, difficulty],
    queryFn: () =>
      listQuestions({
        status: 'approved',
        search: debouncedSearch || undefined,
      }),
  });

  const filteredData = (data?.data ?? []).filter(
    (question) => difficulty === 'all' || question.difficulty === difficulty,
  );

  const columns: TableColumn<Question>[] = [
    { key: 'question_text', header: 'Question', render: (row) => row.question_text ?? '—' },
    { key: 'subject', header: 'Subject', render: (row) => row.subject?.name ?? row.subject_id },
    { key: 'topic', header: 'Topic', render: (row) => row.topic?.name ?? row.topic_id },
    {
      key: 'difficulty',
      header: 'Difficulty',
      render: (row) => <Badge tone="blue">{row.difficulty ?? '—'}</Badge>,
    },
    { key: 'marks', header: 'Marks', render: (row) => row.marks ?? 0 },
  ];

  return (
    <div>
      <PageHeader title="Question bank" />

      <div className="mb-4 flex flex-wrap gap-3">
        <input
          type="search"
          placeholder="Search approved questions…"
          value={search}
          onChange={(event) => {
            setSearch(event.target.value);
            applySearch(event.target.value);
          }}
          className={`w-64 ${inputClassName}`}
        />
        <select
          value={difficulty}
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

      <Table
        columns={columns}
        data={filteredData}
        rowKey={(row) => row.id}
        isLoading={isLoading}
        emptyMessage="No approved questions match your filters."
      />
    </div>
  );
}

export default QuestionBankPage;
