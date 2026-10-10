import { useMemo, useState } from 'react';
import { Link } from 'react-router-dom';
import {
  useArchiveQuestion,
  useQuestionPipeline,
  useQuestionsByStatus,
  useRestoreQuestion,
} from '@/features/questions/useQuestionPipeline';
import { Button } from '@/components/Button';
import { Modal } from '@/components/Modal';
import { PageHeader } from '@/components/PageHeader';
import { Spinner } from '@/components/Spinner';
import { Table } from '@/components/Table';
import type { TableColumn } from '@/components/Table';
import { Badge } from '@/components/Badge';
import { formatDate } from '@/utils/formatDate';
import { truncateText } from '@/utils/ui';
import { usePermissions } from '@/hooks/usePermissions';
import { useAuth } from '@/hooks/useAuth';
import type { Question } from '@/types';

/**
 * Admin pipeline board for the question bank: five workflow stages
 * (draft → pending → approved / rejected → archived), each with a live
 * count and a browsable table. Archive/restore are admin lifecycle
 * controls wired to the backend's QuestionPolicy::archive rule.
 */

type StageStatus = 'draft' | 'pending' | 'approved' | 'rejected' | 'archived';

const STAGES: { status: StageStatus; label: string; tone: 'gray' | 'yellow' | 'green' | 'red' | 'blue' }[] = [
  { status: 'draft', label: 'Draft', tone: 'gray' },
  { status: 'pending', label: 'Pending review', tone: 'yellow' },
  { status: 'approved', label: 'Approved', tone: 'green' },
  { status: 'rejected', label: 'Rejected', tone: 'red' },
  { status: 'archived', label: 'Archived', tone: 'blue' },
];

export function QuestionBankPipelinePage() {
  const { user } = useAuth();
  const permissions = usePermissions();

  // Archiving is org-wide for it-admin, directorate-scoped for
  // admin/superadmin; matches backend QuestionPolicy::archive.
  const canArchive = permissions.isItAdmin() || permissions.isSuperadmin() || permissions.isAdmin();

  const { data: pipeline, isLoading } = useQuestionPipeline();
  const archiveMutation = useArchiveQuestion();
  const restoreMutation = useRestoreQuestion();

  const [selectedStage, setSelectedStage] = useState<StageStatus>('pending');
  const [confirmTarget, setConfirmTarget] = useState<Question | null>(null);

  const { data: stageData, isLoading: stageLoading } = useQuestionsByStatus(
    useMemo(() => ({ status: selectedStage, per_page: 25 }), [selectedStage]),
  );

  const counts = pipeline?.counts;
  const total = pipeline?.total ?? 0;

  const stageColumns: TableColumn<Question>[] = [
    {
      key: 'question_text',
      header: 'Question',
      render: (row) => (
        <Link to={`/questions/${row.id}`} className="text-brand-600 hover:underline">
          {truncateText(row.question_text) || '—'}
        </Link>
      ),
    },
    { key: 'subject', header: 'Subject', render: (row) => row.subject?.name ?? row.subject_id },
    { key: 'author', header: 'Author', render: (row) => row.author?.name ?? '—' },
    {
      key: 'difficulty',
      header: 'Difficulty',
      render: (row) => <Badge tone="blue">{row.difficulty ?? '—'}</Badge>,
    },
    { key: 'updated_at', header: 'Updated', render: (row) => formatDate(row.updated_at) },
    ...(canArchive
      ? [
          {
            key: 'actions',
            header: 'Actions',
            render: (row: Question) =>
              row.status === 'archived' ? (
                <Button
                  variant="secondary"
                  isLoading={restoreMutation.isPending && restoreMutation.variables === row.id}
                  onClick={() => restoreMutation.mutate(row.id)}
                >
                  Restore
                </Button>
              ) : row.status === 'approved' || row.status === 'rejected' ? (
                <Button variant="danger" onClick={() => setConfirmTarget(row)}>
                  Archive
                </Button>
              ) : null,
          } satisfies TableColumn<Question>,
        ]
      : []),
  ];

  if (isLoading || !pipeline || !counts) {
    return <Spinner label="Loading question pipeline…" size="lg" />;
  }

  return (
    <div>
      <PageHeader
        title="Question bank pipeline"
        actions={
          <Link to="/questions/new">
            <Button>New question</Button>
          </Link>
        }
      />
      <p className="mb-4 text-sm text-gray-500">
        {total} question{total === 1 ? '' : 's'} in the bank, grouped by workflow stage. Approved
        questions feed blueprint generation; archived ones are out of the active pool.
        {user?.role === 'admin' && ' Archive/restore is scoped to your directorate.'}
      </p>

      {/* Stage tiles: click to browse that stage's questions */}
      <div className="mb-6 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5">
        {STAGES.map((stage) => (
          <button
            key={stage.status}
            type="button"
            onClick={() => setSelectedStage(stage.status)}
            className={`rounded-lg border p-4 text-left transition-colors ${
              selectedStage === stage.status
                ? 'border-brand-600 bg-brand-50 ring-1 ring-brand-600'
                : 'border-gray-200 bg-white hover:bg-gray-50'
            }`}
            aria-pressed={selectedStage === stage.status}
          >
            <p className="text-2xl font-bold text-gray-900">{counts[stage.status]}</p>
            <Badge tone={stage.tone}>{stage.label}</Badge>
          </button>
        ))}
      </div>

      <h2 className="mb-2 text-sm font-semibold uppercase tracking-wide text-gray-500">
        {STAGES.find((s) => s.status === selectedStage)?.label} questions
      </h2>

      <Table
        columns={stageColumns}
        data={stageData?.data ?? []}
        rowKey={(row) => row.id}
        isLoading={stageLoading}
        emptyMessage={`No ${selectedStage} questions right now.`}
      />

      {archiveMutation.isError && (
        <p className="mt-3 text-sm text-red-700" role="alert">
          {archiveMutation.error instanceof Error
            ? archiveMutation.error.message
            : 'Archiving failed.'}
        </p>
      )}

      <Modal
        isOpen={confirmTarget !== null}
        title="Archive question?"
        onClose={() => setConfirmTarget(null)}
        footer={
          <>
            <Button variant="secondary" onClick={() => setConfirmTarget(null)}>
              Cancel
            </Button>
            <Button
              variant="danger"
              isLoading={archiveMutation.isPending}
              onClick={() => {
                if (!confirmTarget) return;
                archiveMutation.mutate(confirmTarget.id, {
                  onSuccess: () => setConfirmTarget(null),
                });
              }}
            >
              Archive
            </Button>
          </>
        }
      >
        <p className="text-sm text-gray-600">
          Archiving pulls this question out of the active pool: it will no longer be picked by
          blueprint generation or question sets. History is preserved and it can be restored at any
          time.
        </p>
      </Modal>
    </div>
  );
}

export default QuestionBankPipelinePage;
