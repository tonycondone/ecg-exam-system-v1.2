import { useState } from 'react';
import { Link } from 'react-router-dom';
import {
  useApprovalQueue,
  useApproveQuestion,
  useRejectQuestion,
} from '@/features/approvals/useApprovals';
import { Table } from '@/components/Table';
import type { TableColumn } from '@/components/Table';
import { Button } from '@/components/Button';
import { Modal } from '@/components/Modal';
import { formatDate } from '@/utils/formatDate';
import type { Question } from '@/types';

export function ApprovalQueuePage() {
  const [page] = useState(1);
  const { data, isLoading } = useApprovalQueue(page);
  const approveMutation = useApproveQuestion();
  const rejectMutation = useRejectQuestion();

  const [rejectTarget, setRejectTarget] = useState<Question | null>(null);
  const [rejectComment, setRejectComment] = useState('');

  const closeRejectModal = () => {
    setRejectTarget(null);
    setRejectComment('');
  };

  const confirmReject = () => {
    if (!rejectTarget) return;
    rejectMutation.mutate(
      { id: rejectTarget.id, comment: rejectComment },
      { onSuccess: closeRejectModal },
    );
  };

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
    { key: 'subject', header: 'Subject', render: (row) => row.subject?.name ?? row.subject_id },
    { key: 'author', header: 'Author', render: (row) => row.author?.name ?? '—' },
    { key: 'created_at', header: 'Submitted', render: (row) => formatDate(row.created_at) },
    {
      key: 'actions',
      header: 'Actions',
      render: (row) => (
        <div className="flex gap-2">
          <Button
            variant="primary"
            isLoading={approveMutation.isPending && approveMutation.variables === row.id}
            onClick={() => approveMutation.mutate(row.id)}
          >
            Approve
          </Button>
          <Button variant="danger" onClick={() => setRejectTarget(row)}>
            Reject
          </Button>
        </div>
      ),
    },
  ];

  return (
    <div>
      <h1 className="mb-4 text-2xl font-bold text-gray-900">Approval queue</h1>
      <Table
        columns={columns}
        data={data?.data ?? []}
        rowKey={(row) => row.id}
        isLoading={isLoading}
        emptyMessage="No questions are awaiting review."
      />

      <Modal
        isOpen={rejectTarget !== null}
        title="Reject question"
        onClose={closeRejectModal}
        footer={
          <>
            <Button variant="secondary" onClick={closeRejectModal}>
              Cancel
            </Button>
            <Button
              variant="danger"
              isLoading={rejectMutation.isPending}
              disabled={rejectComment.trim().length === 0}
              onClick={confirmReject}
            >
              Confirm rejection
            </Button>
          </>
        }
      >
        <label htmlFor="reject-comment" className="mb-1 block text-sm font-medium text-gray-700">
          Reason for rejection
        </label>
        <textarea
          id="reject-comment"
          rows={3}
          value={rejectComment}
          onChange={(event) => setRejectComment(event.target.value)}
          className="w-full rounded-md border border-gray-300 px-3 py-2 text-sm"
          placeholder="Explain what needs to change before this question can be approved…"
        />
      </Modal>
    </div>
  );
}

export default ApprovalQueuePage;
