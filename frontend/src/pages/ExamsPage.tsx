import { useState } from 'react';
import { Link } from 'react-router-dom';
import { Badge } from '@/components/Badge';
import { Button } from '@/components/Button';
import { Modal } from '@/components/Modal';
import { PageHeader } from '@/components/PageHeader';
import { Table } from '@/components/Table';
import type { TableColumn } from '@/components/Table';
import { Spinner } from '@/components/Spinner';
import { useExamResults, useExamsList, usePublishExam } from '@/features/exams/useExams';
import { formatDate } from '@/utils/formatDate';
import type { ExamSummary } from '@/types';

/** Status tone per the backend exam enum (draft/published/closed). */
const EXAM_TONE: Record<ExamSummary['status'], 'gray' | 'green' | 'red'> = {
  draft: 'gray',
  published: 'green',
  closed: 'red',
};


export function ExamsPage() {
  const { data, isLoading } = useExamsList({ per_page: 50 });
  const publishMutation = usePublishExam();
  const [resultsFor, setResultsFor] = useState<ExamSummary | null>(null);

  const columns: TableColumn<ExamSummary>[] = [
    { key: 'title', header: 'Exam', render: (row) => row.title ?? row.name },
    { key: 'questions', header: 'Questions', render: (row) => row.question_count ?? 0 },
    { key: 'duration', header: 'Duration', render: (row) => `${row.duration_minutes} min` },
    { key: 'pass_mark', header: 'Pass mark', render: (row) => row.pass_mark ?? '—' },
    {
      key: 'status',
      header: 'Status',
      render: (row) => <Badge tone={EXAM_TONE[row.status]}>{row.status}</Badge>,
    },
    { key: 'created_at', header: 'Created', render: (row) => formatDate(row.created_at) },
    {
      key: 'actions',
      header: 'Actions',
      render: (row) => (
        <div className="flex gap-2">
          <Button
            variant="secondary"
            disabled={row.status !== 'draft'}
            isLoading={publishMutation.isPending && publishMutation.variables === row.id}
            onClick={() => publishMutation.mutate(row.id)}
          >
            Publish
          </Button>
          <Button variant="ghost" onClick={() => setResultsFor(row)}>
            Results
          </Button>
        </div>
      ),
    },
  ];

  return (
    <div>
      <PageHeader
        title="Exams"
        actions={
          <Link to="/exam-blueprints">
            <Button>Build blueprint</Button>
          </Link>
        }
      />
      <p className="mb-3 text-sm text-gray-500">
        Draft exams stay hidden from candidates. Publishing requires at least one question
        attached.
      </p>

      <Table
        columns={columns}
        data={data?.data ?? []}
        rowKey={(row) => row.id}
        isLoading={isLoading}
        emptyMessage="No exams yet — build a blueprint and generate one."
      />

      {publishMutation.isError && (
        <p className="mt-3 text-sm text-red-700" role="alert">
          {publishMutation.error instanceof Error
            ? `${publishMutation.error.message}`
            : 'Publishing failed.'}
        </p>
      )}

      {resultsFor !== null && (
        <ResultsModal
          examId={resultsFor.id}
          examTitle={resultsFor.title ?? resultsFor.name ?? `Exam #${resultsFor.id}`}
          onClose={() => setResultsFor(null)}
        />
      )}
    </div>
  );
}

function ResultsModal({
  examId,
  examTitle,
  onClose,
}: {
  examId: number;
  examTitle: string;
  onClose: () => void;
}) {
  const { data, isLoading } = useExamResults(examId);
  const summary = data?.summary ?? null;

  return (
    <Modal isOpen title={`Results — ${examTitle}`} onClose={onClose}>
      {isLoading || !summary ? (
        <Spinner label="Loading results…" size="sm" />
      ) : (
        <dl className="grid grid-cols-2 gap-2 text-sm">
          <dt className="font-medium text-gray-500">Total attempts</dt>
          <dd>{summary.total_attempts}</dd>
          <dt className="font-medium text-gray-500">Passed</dt>
          <dd>
            <Badge tone="green">{String(summary.passed)}</Badge>
          </dd>
          <dt className="font-medium text-gray-500">Failed</dt>
          <dd>
            <Badge tone="red">{String(summary.failed)}</Badge>
          </dd>
          <dt className="font-medium text-gray-500">Average score</dt>
          <dd>{summary.average_score}</dd>
          <dt className="font-medium text-gray-500">Average %</dt>
          <dd>{summary.average_percentage}%</dd>
        </dl>
      )}
    </Modal>
  );
}

export default ExamsPage;
