import { Link } from 'react-router-dom';
import { useApprovalQueue } from '@/features/approvals/useApprovals';
import { ReviewActions } from '@/features/approvals/ReviewActions';
import { PageHeader } from '@/components/PageHeader';
import { Pager } from '@/components/Pager';
import { Table } from '@/components/Table';
import type { TableColumn } from '@/components/Table';
import { usePagination } from '@/hooks/usePagination';
import { formatDate } from '@/utils/formatDate';

import { truncateText } from '@/utils/ui';
import type { Question } from '@/types';

export function ApprovalQueuePage() {
  const { listRef, page, setPage, pageSize } = usePagination({ rowHeight: 58 });
  const { data, isLoading } = useApprovalQueue(page, pageSize);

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
    { key: 'subject', header: 'Subject', render: (row) => row.subject?.name ?? row.subject_id },
    { key: 'author', header: 'Written by', render: (row) => row.author?.name ?? '—' },
    { key: 'submitted_at', header: 'Submitted', render: (row) => formatDate(row.submitted_at ?? row.created_at) },
    {
      key: 'actions',
      header: 'Actions',
      render: (row) => <ReviewActions questionId={row.id} layout="menu" />,
    },
  ];

  return (
    <div>
      <PageHeader title="Approval queue" />
      <div ref={listRef}>
        <Table
          columns={columns}
          data={data?.data ?? []}
          rowKey={(row) => row.id}
          isLoading={isLoading}
          emptyMessage="No questions are waiting for review. Questions appear here once their author submits them."
        />
        <Pager page={page} pageSize={pageSize} total={data?.meta.total ?? 0} onPage={setPage} noun="questions" />
      </div>
    </div>
  );
}

export default ApprovalQueuePage;
