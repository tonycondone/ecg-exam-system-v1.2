import { NavLink, Outlet } from 'react-router-dom';
import { useAuth } from '@/hooks/useAuth';
import { usePermissions } from '@/hooks/usePermissions';
import { Button } from '@/components/Button';

const navLinkClass = ({ isActive }: { isActive: boolean }) =>
  `rounded-md px-3 py-2 text-sm font-medium ${
    isActive ? 'bg-brand-100 text-brand-700' : 'text-gray-600 hover:bg-gray-100'
  }`;

export function AppLayout() {
  const { user, logout } = useAuth();
  const permissions = usePermissions();

  return (
    <div className="flex min-h-screen flex-col">
      <header className="border-b border-gray-200 bg-white">
        <div className="mx-auto flex max-w-7xl items-center justify-between px-4 py-3">
          <div className="flex items-center gap-6">
            <span className="text-lg font-bold text-brand-700">ECG Exam System</span>
            <nav className="flex gap-1">
              <NavLink to="/dashboard" className={navLinkClass}>
                Dashboard
              </NavLink>
              {permissions.canManageQuestions() && (
                <NavLink to="/questions" className={navLinkClass}>
                  Questions
                </NavLink>
              )}
              {permissions.canApprove() && (
                <NavLink to="/approvals" className={navLinkClass}>
                  Approvals
                </NavLink>
              )}
              {permissions.canManageQuestions() && (
                <NavLink to="/question-pipeline" className={navLinkClass}>
                  Pipeline
                </NavLink>
              )}
              <NavLink to="/question-bank" className={navLinkClass}>
                Question Bank
              </NavLink>
              {permissions.canManageExams() && (
                <>
                  <NavLink to="/exam-blueprints" className={navLinkClass}>
                    Blueprints
                  </NavLink>
                  <NavLink to="/exam-generation" className={navLinkClass}>
                    Generate Exam
                  </NavLink>
                  <NavLink to="/exams" className={navLinkClass} end>
                    Exams
                  </NavLink>
                </>
              )}
              {permissions.isCandidate() && (
                <NavLink to="/my-exams" className={navLinkClass}>
                  My Exams
                </NavLink>
              )}
              {permissions.canManageUsers() && (
                <>
                  <NavLink to="/users" className={navLinkClass}>
                    Users
                  </NavLink>
                  <NavLink to="/departments" className={navLinkClass}>
                    Departments
                  </NavLink>
                </>
              )}
            </nav>
          </div>
          <div className="flex items-center gap-3">
            <span className="text-sm text-gray-600">
              {user?.name} <span className="text-gray-400">({user?.role})</span>
            </span>
            <Button variant="secondary" onClick={() => void logout()}>
              Log out
            </Button>
          </div>
        </div>
      </header>
      <main className="mx-auto w-full max-w-7xl flex-1 px-4 py-6">
        <Outlet />
      </main>
    </div>
  );
}
