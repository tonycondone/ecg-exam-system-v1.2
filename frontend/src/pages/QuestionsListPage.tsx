import { useState } from 'react';
import { Link } from 'react-router-dom';
import { useQuestionsList, useSubmitQuestionForReview } from '@/features/questions/useQuestions';
import { QuestionStatusBadge } from '@/features/questions/statusBadge';
import { Table } from '@/components/Table';
import type { TableColumn } from '@/components/Table';
import { Button } from '@/components/Button';
import { formatDate } from '@/utils/formatDate';
import type { Question, QuestionStatus } from '@/types';

const TABS: { key: QuestionStatus | 'all'; label: string }[] = [
  { key: 'all', label: 'All' },
  { key: 'draft', label: 'Draft' },
  { key: 'pending', label: 'Pending' },
  { key: 'approved', label: 'Approved' },
  { key: 'rejected', label: 'Rejected' },
];

export function QuestionsListPage() {
  const [activeTab, setActiveTab] = useState<QuestionStatus | 'all'>('all');
  const { data, isLoading } = useQuestionsList(
    activeTab === 'all' ? {} : { status: activeTab },
  );
  const submitForReview = useSubmitQuestionForReview();

  const columns: TableColumn<Question>[] = [
    {
      key: 'question_text',
      header: 'Question',
      render: (row) => {
        const text = row.question_text ?? '';
        return (
          <Link to={`/questions/${row.id}`} className="text-brand-600 hover:underline">
            {text.length > 80 ? `${text.slice(0, 80)}…` : text}
          </Link>
        );
      },
    },
    { key: 'question_type', header: 'Type', render: (row) => row.question_type ?? '—' },
    { key: 'difficulty', header: 'Difficulty', render: (row) => row.difficulty ?? '—' },
    { key: 'marks', header: 'Marks', render: (row) => row.marks ?? 0 },
    {
      key: 'status',
      header: 'Status',
      render: (row) => <QuestionStatusBadge status={row.status} />,
    },
    { key: 'created_at', header: 'Created', render: (row) => formatDate(row.created_at) },
    {
      key: 'actions',
      header: 'Actions',
      render: (row) =>
        row.status === 'draft' ? (
          <Button
            variant="secondary"
            isLoading={submitForReview.isPending && submitForReview.variables === row.id}
            onClick={() => submitForReview.mutate(row.id)}
          >
            Submit for review
          </Button>
        ) : null,
    },
  ];

  return (
    <div>
      <div className="mb-4 flex items-center justify-between">
        <h1 className="text-2xl font-bold text-gray-900">Questions</h1>
        <Link to="/questions/new">
          <Button>New question</Button>
        </Link>
      </div>

      <div className="mb-4 flex gap-1 border-b border-gray-200">
        {TABS.map((tab) => (
          <button
            key={tab.key}
            type="button"
            onClick={() => setActiveTab(tab.key)}
            className={`px-3 py-2 text-sm font-medium ${
              activeTab === tab.key
                ? 'border-b-2 border-brand-600 text-brand-700'
                : 'text-gray-500 hover:text-gray-700'
            }`}
          >
            {tab.label}
          </button>
        ))}
      </div>

      <Table
        columns={columns}
        data={data?.data ?? []}
        rowKey={(row) => row.id}
        isLoading={isLoading}
        emptyMessage="No questions found for this filter."
      />
    </div>
  );
}

export default QuestionsListPage;
