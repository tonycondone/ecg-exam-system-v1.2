import { Navigate, Route, Routes } from 'react-router-dom';
import { AppLayout } from '@/components/AppLayout';
import { ProtectedRoute } from '@/components/ProtectedRoute';
import { LoginPage } from '@/pages/LoginPage';
import { ChangePasswordPage } from '@/pages/ChangePasswordPage';
import { TwoFactorPage } from '@/pages/TwoFactorPage';
import { ForgotPasswordPage } from '@/pages/ForgotPasswordPage';
import { DashboardPage } from '@/pages/DashboardPage';
import { QuestionsListPage } from '@/pages/QuestionsListPage';
import { QuestionEditorPage } from '@/pages/QuestionEditorPage';
import { QuestionImportPage } from '@/pages/QuestionImportPage';
import { ApprovalQueuePage } from '@/pages/ApprovalQueuePage';
import { QuestionBankPage } from '@/pages/QuestionBankPage';
import { QuestionSetPage, QuestionSetsPage } from '@/pages/QuestionSetsPage';
import { UsersPage } from '@/pages/UsersPage';
import { DepartmentPage } from '@/pages/DepartmentPage';
import { UnauthorizedPage } from '@/pages/UnauthorizedPage';
import { NotFoundPage } from '@/pages/NotFoundPage';
import { AdminDashboardPage } from '@/pages/admin/AdminDashboardPage';
import { JobRolesPage } from '@/pages/admin/JobRolesPage';
import { DirectoratesPage } from '@/pages/admin/DirectoratesPage';
import { DirectorateFormPage, JobRoleFormPage, SubjectFormPage } from '@/pages/admin/OrganisationFormPages';
import { ActivityLogPage, SignInHistoryPage } from '@/pages/admin/LogsPages';
import { AccountPage } from '@/pages/admin/AccountPage';
import { useAuth } from '@/hooks/useAuth';

/** IT admins land on the account console; everyone else on their own dashboard. */
function RoleDashboard() {
  const { user } = useAuth();
  return user?.role === 'it-admin' ? <AdminDashboardPage /> : <DashboardPage />;
}

/**
 * Central route table. Role-based guarding is applied per-route via
 * `ProtectedRoute`'s `allowedRoles` prop:
 *  - it-admin: the account console only (users, organisation, logs). IT
 *    admins manage accounts and never see question content.
 *  - admin: writes questions for their directorate and sees only their own.
 *  - superadmin: sees every question in their directorate, approves or
 *    rejects them, writes questions too, and draws random question sets.
 */
export function AppRoutes() {
  return (
    <Routes>
      <Route path="/login" element={<LoginPage />} />
      <Route path="/login/verify" element={<TwoFactorPage />} />
      <Route path="/forgot-password" element={<ForgotPasswordPage />} />
      <Route path="/unauthorized" element={<UnauthorizedPage />} />
      <Route
        path="/change-password"
        element={
          <ProtectedRoute>
            <ChangePasswordPage />
          </ProtectedRoute>
        }
      />

      <Route
        element={
          <ProtectedRoute>
            <AppLayout />
          </ProtectedRoute>
        }
      >
        <Route path="/" element={<Navigate to="/dashboard" replace />} />
        <Route path="/dashboard" element={<RoleDashboard />} />

        <Route
          path="/questions"
          element={
            <ProtectedRoute allowedRoles={['admin', 'superadmin']}>
              <QuestionsListPage />
            </ProtectedRoute>
          }
        />
        <Route
          path="/questions/new"
          element={
            <ProtectedRoute allowedRoles={['admin', 'superadmin']}>
              <QuestionEditorPage />
            </ProtectedRoute>
          }
        />
        <Route
          path="/questions/import"
          element={
            <ProtectedRoute allowedRoles={['admin', 'superadmin']}>
              <QuestionImportPage />
            </ProtectedRoute>
          }
        />
        <Route
          path="/questions/:id"
          element={
            <ProtectedRoute allowedRoles={['admin', 'superadmin']}>
              <QuestionEditorPage />
            </ProtectedRoute>
          }
        />

        <Route
          path="/approvals"
          element={
            <ProtectedRoute allowedRoles={['superadmin']}>
              <ApprovalQueuePage />
            </ProtectedRoute>
          }
        />

        <Route path="/question-pipeline" element={<Navigate to="/dashboard" replace />} />

        <Route
          path="/question-bank"
          element={
            <ProtectedRoute allowedRoles={['superadmin']}>
              <QuestionBankPage />
            </ProtectedRoute>
          }
        />
        <Route
          path="/question-sets"
          element={
            <ProtectedRoute allowedRoles={['superadmin']}>
              <QuestionSetsPage />
            </ProtectedRoute>
          }
        />
        <Route
          path="/question-sets/:id"
          element={
            <ProtectedRoute allowedRoles={['superadmin']}>
              <QuestionSetPage />
            </ProtectedRoute>
          }
        />

        <Route
          path="/users"
          element={
            <ProtectedRoute allowedRoles={['it-admin']}>
              <UsersPage />
            </ProtectedRoute>
          }
        />
        <Route
          path="/departments"
          element={
            <ProtectedRoute allowedRoles={['it-admin']}>
              <DepartmentPage />
            </ProtectedRoute>
          }
        />

        {/* IT admin console: accounts and organisation only. */}
        <Route
          path="/directorates"
          element={
            <ProtectedRoute allowedRoles={['it-admin']}>
              <DirectoratesPage />
            </ProtectedRoute>
          }
        />
        <Route
          path="/directorates/new"
          element={
            <ProtectedRoute allowedRoles={['it-admin']}>
              <DirectorateFormPage />
            </ProtectedRoute>
          }
        />
        <Route
          path="/directorates/:id/edit"
          element={
            <ProtectedRoute allowedRoles={['it-admin']}>
              <DirectorateFormPage />
            </ProtectedRoute>
          }
        />
        <Route
          path="/job-roles/new"
          element={
            <ProtectedRoute allowedRoles={['it-admin']}>
              <JobRoleFormPage />
            </ProtectedRoute>
          }
        />
        <Route
          path="/job-roles/:id/edit"
          element={
            <ProtectedRoute allowedRoles={['it-admin']}>
              <JobRoleFormPage />
            </ProtectedRoute>
          }
        />
        <Route
          path="/subjects/new"
          element={
            <ProtectedRoute allowedRoles={['it-admin']}>
              <SubjectFormPage />
            </ProtectedRoute>
          }
        />
        <Route
          path="/job-roles"
          element={
            <ProtectedRoute allowedRoles={['it-admin']}>
              <JobRolesPage />
            </ProtectedRoute>
          }
        />
        <Route
          path="/activity"
          element={
            <ProtectedRoute allowedRoles={['it-admin']}>
              <ActivityLogPage />
            </ProtectedRoute>
          }
        />
        <Route
          path="/sign-ins"
          element={
            <ProtectedRoute allowedRoles={['it-admin']}>
              <SignInHistoryPage />
            </ProtectedRoute>
          }
        />
        <Route
          path="/account"
          element={
            <ProtectedRoute allowedRoles={['it-admin']}>
              <AccountPage />
            </ProtectedRoute>
          }
        />
      </Route>

      <Route path="*" element={<NotFoundPage />} />
    </Routes>
  );
}
