import { useQuery } from '@tanstack/react-query';
import { ObjectStatus, Panel } from '@ui5/webcomponents-react';
import { usePermissions } from '@/hooks/usePermissions';
import { useAuth } from '@/hooks/useAuth';
import { listQuestions, listApprovalQueue } from '@/api/questions';
import { listCandidateExams } from '@/api/exams';
import { listUsers } from '@/api/users';
import { Spinner } from '@/components/Spinner';

interface SummaryCardProps {
  label: string;
  value: number | string;
  tone?: 'default' | 'warning';
}

function SummaryCard({ label, value, tone = 'default' }: SummaryCardProps) {
  return (
    <Panel headerText={label} className="h-full">
      <ObjectStatus
        large
        state={tone === 'warning' ? 'Critical' : 'None'}
        className="px-4 pb-4 text-3xl font-bold"
      >
        {value}
      </ObjectStatus>
    </Panel>
  );
}

export function DashboardPage() {
  const { user } = useAuth();
  const permissions = usePermissions();

  const draftQuery = useQuery({
    queryKey: ['questions', { status: 'draft' }],
    queryFn: () => listQuestions({ status: 'draft', per_page: 1 }),
    enabled: permissions.canManageQuestions(),
  });

  const approvedQuery = useQuery({
    queryKey: ['questions', { status: 'approved' }],
    queryFn: () => listQuestions({ status: 'approved', per_page: 1 }),
    enabled: permissions.canManageQuestions() || permissions.isCandidate(),
  });

  const approvalQueueQuery = useQuery({
    queryKey: ['approvals', 'queue'],
    queryFn: () => listApprovalQueue({ per_page: 1 }),
    enabled: permissions.canApprove(),
  });

  const usersQuery = useQuery({
    queryKey: ['users', { per_page: 1 }],
    queryFn: () => listUsers({ per_page: 1 }),
    enabled: permissions.canManageUsers(),
  });

  const myExamsQuery = useQuery({
    queryKey: ['exams', 'mine'],
    queryFn: listCandidateExams,
    enabled: permissions.isCandidate(),
  });

  const isLoading =
    draftQuery.isLoading ||
    approvedQuery.isLoading ||
    approvalQueueQuery.isLoading ||
    usersQuery.isLoading ||
    myExamsQuery.isLoading;

  return (
    <div>
      <h1 className="mb-1 text-2xl font-bold text-gray-900">Welcome back, {user?.name}</h1>
      <p className="mb-6 text-gray-500">Here&apos;s a snapshot of what needs your attention.</p>

      {isLoading && <Spinner label="Loading dashboard…" />}

      <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
        {permissions.canManageQuestions() && draftQuery.data && (
          <SummaryCard label="Draft questions" value={draftQuery.data.meta.total} />
        )}
        {(permissions.canManageQuestions() || permissions.isCandidate()) && approvedQuery.data && (
          <SummaryCard label="Approved questions" value={approvedQuery.data.meta.total} />
        )}
        {permissions.canApprove() && approvalQueueQuery.data && (
          <SummaryCard
            label="Pending approvals"
            value={approvalQueueQuery.data.meta.total}
            tone={approvalQueueQuery.data.meta.total > 0 ? 'warning' : 'default'}
          />
        )}
        {permissions.canManageUsers() && usersQuery.data && (
          <SummaryCard label="Total users" value={usersQuery.data.meta.total} />
        )}
        {permissions.isCandidate() && myExamsQuery.data && (
          <SummaryCard label="Exams assigned to you" value={myExamsQuery.data.length} />
        )}
      </div>
    </div>
  );
}

export default DashboardPage;
