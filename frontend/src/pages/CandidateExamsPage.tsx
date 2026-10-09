import { useQuery } from '@tanstack/react-query';
import { Link } from 'react-router-dom';
import { listCandidateExams } from '@/api/exams';
import { PageHeader } from '@/components/PageHeader';
import { Table } from '@/components/Table';
import type { TableColumn } from '@/components/Table';
import { Badge } from '@/components/Badge';
import { Button } from '@/components/Button';
import { formatDateTime } from '@/utils/formatDate';

import type { ExamSummary } from '@/types';

export function CandidateExamsPage() {
  const { data, isLoading } = useQuery({
    queryKey: ['exams', 'mine'],
    queryFn: listCandidateExams,
  });

  const columns: TableColumn<ExamSummary>[] = [
    { key: 'title', header: 'Exam', render: (row) => row.title },
    { key: 'questions', header: 'Questions', render: (row) => row.question_count },
    { key: 'duration', header: 'Duration', render: (row) => `${row.duration_minutes} min` },
    {
      key: 'window',
      header: 'Window',
      render: (row) =>
        row.starts_at && row.ends_at
          ? `${formatDateTime(row.starts_at)} – ${formatDateTime(row.ends_at)}`
          : 'Open now',
    },
    {
      key: 'status',
      header: 'Status',
      render: (row) => (
        <Badge tone={row.status === 'published' ? 'green' : 'gray'}>{row.status}</Badge>
      ),
    },
    {
      key: 'actions',
      header: 'Actions',
      render: (row) => (
        <Link to={`/exams/${row.id}/take`}>
          <Button disabled={row.status !== 'published'}>Start exam</Button>
        </Link>
      ),
    },
  ];

  return (
    <div>
      <PageHeader title="My exams" />
      <Table
        columns={columns}
        data={data ?? []}
        rowKey={(row) => row.id}
        isLoading={isLoading}
        emptyMessage="You have no exams assigned at this time."
      />
    </div>
  );
}

export default CandidateExamsPage;
