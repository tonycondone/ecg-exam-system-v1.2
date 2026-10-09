import { useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import { listQuestions } from '@/api/questions';
import { Table } from '@/components/Table';
import type { TableColumn } from '@/components/Table';
import { Badge } from '@/components/Badge';
import { debounce } from '@/utils/debounce';
import type { DifficultyLevel, Question } from '@/types';

const DIFFICULTY_OPTIONS: (DifficultyLevel | 'all')[] = ['all', 'easy', 'medium', 'hard'];

export function QuestionBankPage() {
  const [search, setSearch] = useState('');
  const [debouncedSearch, setDebouncedSearch] = useState('');
  const [difficulty, setDifficulty] = useState<DifficultyLevel | 'all'>('all');

  const handleSearchChange = debounce((value: string) => setDebouncedSearch(value), 300);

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
      <h1 className="mb-4 text-2xl font-bold text-gray-900">Question bank</h1>

      <div className="mb-4 flex flex-wrap gap-3">
        <input
          type="search"
          placeholder="Search approved questions…"
          value={search}
          onChange={(event) => {
            setSearch(event.target.value);
            handleSearchChange(event.target.value);
          }}
          className="w-64 rounded-md border border-gray-300 px-3 py-2 text-sm"
        />
        <select
          value={difficulty}
          onChange={(event) => setDifficulty(event.target.value as DifficultyLevel | 'all')}
          className="rounded-md border border-gray-300 px-3 py-2 text-sm"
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
