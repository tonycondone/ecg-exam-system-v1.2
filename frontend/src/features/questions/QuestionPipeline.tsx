import { useMemo, useState } from 'react';
import { Link } from 'react-router-dom';
import {
  useQuestionPipeline,
  useQuestionsByStatus,
} from '@/features/questions/useQuestionPipeline';
import { Pager } from '@/components/Pager';
import { Spinner } from '@/components/Spinner';
import { usePagination } from '@/hooks/usePagination';
import { Table } from '@/components/Table';
import type { TableColumn } from '@/components/Table';
import { Badge } from '@/components/Badge';
import { Icon } from '@/components/Icon';
import type { IconName } from '@/components/Icon';
import { ReviewActions } from '@/features/approvals/ReviewActions';
import { formatDate } from '@/utils/formatDate';
import { truncateText } from '@/utils/ui';
import { usePermissions } from '@/hooks/usePermissions';
import type { Question } from '@/types';

/**
 * The question pipeline shown on the admin / superadmin dashboard: five
 * workflow stages (draft → pending → approved / rejected → archived), each
 * with a live count and a browsable table. The server scopes it: admins see
 * only their own questions, superadmins their whole directorate.
 *
 * Superadmins approve or reject pending questions from an Actions dropdown;
 * archiving and restoring happen on the question's own page.
 */

type StageStatus = 'draft' | 'pending' | 'approved' | 'rejected' | 'archived';

const STAGES: { status: StageStatus; label: string; icon: IconName }[] = [
  { status: 'draft', label: 'Draft', icon: 'doc' },
  { status: 'pending', label: 'Pending review', icon: 'clock' },
  { status: 'approved', label: 'Approved', icon: 'check' },
  { status: 'rejected', label: 'Rejected', icon: 'x' },
  { status: 'archived', label: 'Archived', icon: 'case' },
];

export function QuestionPipeline() {
  const permissions = usePermissions();
  const isSuperadmin = permissions.isSuperadmin();

  const { data: pipeline, isLoading } = useQuestionPipeline();
  const [selectedStage, setSelectedStage] = useState<StageStatus>('pending');
  // The list sits below the stage tiles; extra reserve for the box padding.
  const { listRef, page, setPage, pageSize } = usePagination({
    rowHeight: 56,
    reserve: 150,
    resetOn: [selectedStage],
  });

  const { data: stageData, isLoading: stageLoading } = useQuestionsByStatus(
    useMemo(
      () => ({ status: selectedStage, page, per_page: pageSize }),
      [selectedStage, page, pageSize],
    ),
  );

  const counts = pipeline?.counts;
  const total = pipeline?.total ?? 0;
  const stageLabel = STAGES.find((s) => s.status === selectedStage)?.label ?? '';

  // Only superadmins review (QuestionPolicy::approve / reject), and only
  // pending questions can be reviewed.
  const showActions = isSuperadmin && selectedStage === 'pending';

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
    { key: 'job_role', header: 'Job role', render: (row) => row.job_role?.name ?? '—' },
    { key: 'subject', header: 'Subject', render: (row) => row.subject?.name ?? row.subject_id },
    ...(isSuperadmin
      ? [
          {
            key: 'author',
            header: 'Written by',
            render: (row: Question) => row.author?.name ?? '—',
          },
        ]
      : []),
    {
      key: 'difficulty',
      header: 'Difficulty',
      render: (row) => <Badge tone="blue">{row.difficulty ?? '—'}</Badge>,
    },
    { key: 'updated_at', header: 'Updated', render: (row) => formatDate(row.updated_at) },
    ...(showActions
      ? [
          {
            key: 'actions',
            header: 'Actions',
            render: (row: Question) => <ReviewActions questionId={row.id} layout="menu" />,
          } satisfies TableColumn<Question>,
        ]
      : []),
  ];

  if (isLoading || !pipeline || !counts) {
    return <Spinner label="Loading question pipeline…" size="lg" />;
  }

  // The stage that needs this person's attention turns red, like "Locked
  // out" on the IT admin dashboard: reviews for superadmins, rejected
  // questions (to fix and resubmit) for authors.
  const urgent: StageStatus = isSuperadmin ? 'pending' : 'rejected';

  return (
    <>
      {/* Stage tiles, styled like the IT admin's: click one to list its questions. */}
      <div className="tiles stages">
        {STAGES.map((stage) => (
          <button
            key={stage.status}
            type="button"
            onClick={() => setSelectedStage(stage.status)}
            className={`box tile${stage.status === urgent && counts[stage.status] > 0 ? ' bad' : ''}${
              selectedStage === stage.status ? ' on' : ''
            }`}
            aria-pressed={selectedStage === stage.status}
          >
            <div>
              <Icon name={stage.icon} size={24} />
              <small>{stage.label}</small>
            </div>
            <strong>{counts[stage.status]}</strong>
          </button>
        ))}
      </div>

      <section className="box">
        <div className="box-head">
          <h2>{stageLabel} questions</h2>
          <span className="count">
            {total} question{total === 1 ? '' : 's'} in the bank
            {isSuperadmin ? ' for your directorate' : ' written by you'}
          </span>
        </div>
        <div className="box-body" ref={listRef}>
          <Table
            columns={stageColumns}
            data={stageData?.data ?? []}
            rowKey={(row) => row.id}
            isLoading={stageLoading}
            emptyMessage={`No ${stageLabel.toLowerCase()} questions right now.`}
          />
          <Pager
            page={page}
            pageSize={pageSize}
            total={stageData?.meta.total ?? 0}
            onPage={setPage}
            noun={`${stageLabel.toLowerCase()} questions`}
          />
        </div>
      </section>
    </>
  );
}
