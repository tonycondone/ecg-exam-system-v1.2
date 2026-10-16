import { Link } from 'react-router-dom';
import { useQuery } from '@tanstack/react-query';
import { usePermissions } from '@/hooks/usePermissions';
import { useAuth } from '@/hooks/useAuth';
import { listApprovalQueue } from '@/api/questions';
import { Button } from '@/components/Button';
import { QuestionPipeline } from '@/features/questions/QuestionPipeline';

/**
 * Admin and superadmin home: the question pipeline. IT admins get the
 * account console dashboard instead (see AppRoutes).
 */
export function DashboardPage() {
  const { user } = useAuth();
  const permissions = usePermissions();

  const approvalQueueQuery = useQuery({
    queryKey: ['approvals', 'queue'],
    queryFn: () => listApprovalQueue({ per_page: 1 }),
    enabled: permissions.canApprove(),
  });
  const waiting = approvalQueueQuery.data?.meta.total ?? 0;

  return (
    <div className="dashboard">
      <div className="page-head">
        <div>
          <h1>Welcome back, {user?.name}</h1>
          <p className="muted">
            {permissions.canApprove() && waiting > 0
              ? `${waiting} question${waiting === 1 ? ' is' : 's are'} waiting for your approval.`
              : 'Here’s where your questions stand.'}
          </p>
        </div>
        <div className="flex flex-wrap gap-2">
          {permissions.canApprove() && waiting > 0 && (
            <Link to="/approvals">
              <Button variant="secondary">Review approvals</Button>
            </Link>
          )}
          <Link to="/questions/new">
            <Button>New question</Button>
          </Link>
        </div>
      </div>

      <QuestionPipeline />
    </div>
  );
}

export default DashboardPage;
