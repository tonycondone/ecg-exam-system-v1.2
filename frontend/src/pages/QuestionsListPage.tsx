import { useState } from 'react';
import { Link, useSearchParams } from 'react-router-dom';
import { useAuth } from '@/hooks/useAuth';
import { usePermissions } from '@/hooks/usePermissions';
import { useQuestionsList, useSubmitQuestionForReview } from '@/features/questions/useQuestions';
import { QuestionStatusBadge } from '@/features/questions/statusBadge';
import { PageHeader } from '@/components/PageHeader';
import { Table } from '@/components/Table';
import type { TableColumn } from '@/components/Table';
import { Button } from '@/components/Button';
import { Pager } from '@/components/Pager';
import { usePagination } from '@/hooks/usePagination';
import { formatDate } from '@/utils/formatDate';

import { truncateText } from '@/utils/ui';
import type { Question, QuestionStatus } from '@/types';

const TABS: { key: QuestionStatus | 'all'; label: string }[] = [
  { key: 'all', label: 'All' },
  { key: 'draft', label: 'Draft' },
  { key: 'pending', label: 'Pending' },
  { key: 'approved', label: 'Approved' },
  { key: 'rejected', label: 'Rejected' },
];

export function QuestionsListPage() {
  const { user } = useAuth();
  const permissions = usePermissions();
  const [params] = useSearchParams();
  const [activeTab, setActiveTab] = useState<QuestionStatus | 'all'>(() =>
    TABS.find((tab) => tab.key === params.get('status'))?.key ?? 'all',
  );
  // Rows have a Submit button, so they're a little taller than plain rows.
  const { listRef, page, setPage, pageSize } = usePagination({ rowHeight: 62, resetOn: [activeTab] });
  const { data, isLoading } = useQuestionsList({
    ...(activeTab === 'all' ? {} : { status: activeTab }),
    page,
    per_page: pageSize,
  });
  const submitForReview = useSubmitQuestionForReview();

  const columns: TableColumn<Question>[] = [
    {
      key: 'question_text',
      header: 'Question',
      render: (row) => (
        <Link to={`/questions/${row.id}`} className="text-brand-600 hover:underline">
          {truncateText(row.question_text)}
        </Link>
      ),
    },
    { key: 'job_role', header: 'Job role', render: (row) => row.job_role?.name ?? '—' },
    { key: 'subject', header: 'Subject', render: (row) => row.subject?.name ?? '—' },
    ...(permissions.isSuperadmin()
      ? [{ key: 'author', header: 'Written by', render: (row: Question) => row.author?.name ?? '—' }]
      : []),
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
        // Only the author sends their own draft for review.
        row.status === 'draft' && row.created_by === user?.id ? (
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
      <PageHeader
        title={permissions.isAdmin() ? 'My questions' : 'Questions'}
        actions={
          <div className="flex gap-2">
            <Link to="/questions/import">
              <Button variant="secondary">Upload questions</Button>
            </Link>
            <Link to="/questions/new">
              <Button>New question</Button>
            </Link>
          </div>
        }
      />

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

      <div ref={listRef}>
        <Table
          columns={columns}
          data={data?.data ?? []}
          rowKey={(row) => row.id}
          isLoading={isLoading}
          emptyMessage="No questions found for this filter."
        />
        <Pager page={page} pageSize={pageSize} total={data?.meta.total ?? 0} onPage={setPage} noun="questions" />
      </div>
    </div>
  );
}

export default QuestionsListPage;
