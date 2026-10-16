import { useState } from 'react';
import { useApproveQuestion, useRejectQuestion } from '@/features/approvals/useApprovals';
import { Button } from '@/components/Button';
import { Modal } from '@/components/Modal';
import { RowMenu } from '@/components/RowMenu';
import { inputClassName } from '@/utils/ui';
import type { ApiError } from '@/types';

/**
 * Approve / Reject for one pending question. Superadmins only (the server
 * enforces QuestionPolicy::approve / reject); rejecting asks for a reason,
 * which the author sees so they can fix the question and resubmit.
 */
export function ReviewActions({
  questionId,
  onDone,
  layout = 'buttons',
}: {
  questionId: number;
  /** Called after the decision is saved, e.g. to leave the question's page. */
  onDone?: (decision: 'approved' | 'rejected') => void;
  /** 'menu' folds Approve / Reject into a row's "⋯" dropdown so tables keep their layout. */
  layout?: 'buttons' | 'menu';
}) {
  const approve = useApproveQuestion();
  const reject = useRejectQuestion();
  const [rejecting, setRejecting] = useState(false);
  const [reason, setReason] = useState('');

  const close = () => {
    setRejecting(false);
    setReason('');
  };

  const error = (approve.error ?? reject.error) as ApiError | null;

  const doApprove = () => approve.mutate(questionId, { onSuccess: () => onDone?.('approved') });

  return (
    <>
      {layout === 'menu' ? (
        <div className="flex items-center gap-2">
          {approve.isPending && <span className="text-xs text-gray-500">Approving…</span>}
          {error && !rejecting && (
            <span className="text-xs text-red-700" role="alert">
              {error.message}
            </span>
          )}
          <RowMenu
            label="Question actions"
            items={[
              { label: 'Approve', onSelect: doApprove, disabled: approve.isPending },
              { label: 'Reject', onSelect: () => setRejecting(true), danger: true, disabled: approve.isPending },
            ]}
          />
        </div>
      ) : (
        <div className="flex flex-wrap items-center gap-2">
          <Button isLoading={approve.isPending} disabled={reject.isPending} onClick={doApprove}>
            Approve
          </Button>
          <Button variant="danger" disabled={approve.isPending} onClick={() => setRejecting(true)}>
            Reject
          </Button>
          {error && !rejecting && (
            <span className="text-sm text-red-700" role="alert">
              {error.message}
            </span>
          )}
        </div>
      )}

      <Modal
        isOpen={rejecting}
        title="Reject question"
        onClose={close}
        footer={
          <>
            <Button variant="secondary" onClick={close}>
              Cancel
            </Button>
            <Button
              variant="danger"
              isLoading={reject.isPending}
              disabled={reason.trim().length === 0}
              onClick={() =>
                reject.mutate(
                  { id: questionId, comment: reason.trim() },
                  {
                    onSuccess: () => {
                      close();
                      onDone?.('rejected');
                    },
                  },
                )
              }
            >
              Reject question
            </Button>
          </>
        }
      >
        <label htmlFor={`reject-reason-${questionId}`} className="mb-1 block text-sm font-medium text-gray-700">
          Reason for rejecting
        </label>
        <textarea
          id={`reject-reason-${questionId}`}
          rows={3}
          value={reason}
          onChange={(event) => setReason(event.target.value)}
          className={`w-full ${inputClassName}`}
          placeholder="Tell the author what to change before it can be approved…"
        />
        {reject.error && (
          <p className="mt-2 text-sm text-red-700" role="alert">
            {(reject.error as unknown as ApiError).message}
          </p>
        )}
      </Modal>
    </>
  );
}
