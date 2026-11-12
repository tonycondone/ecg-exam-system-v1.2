import { lazy, Suspense } from 'react';
import { Navigate, Route, Routes } from 'react-router-dom';
import { AppLayout } from '@/components/AppLayout';
import { Spinner } from '@/components/Spinner';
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
import { QuizFormPage, QuizPage, QuizzesPage } from '@/pages/QuizzesPage';
import { CandidateSignInPage, CandidateStartPage } from '@/pages/candidate/CandidatePages';
import { CandidateQuizPage } from '@/pages/candidate/CandidateQuizPage';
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

/** Lazily loaded so the SakaniUI trial's stylesheet never reaches the main bundle. */
const SakaniTrialPage = lazy(() => import('@/pages/SakaniTrialPage'));

/**
 * IT admins land on the account console, invigilators on the quizzes they
 * run; everyone else on their own dashboard.
 */
function RoleDashboard() {
  const { user } = useAuth();
  if (user?.role === 'invigilator') return <Navigate to="/quizzes" replace />;
  return user?.role === 'superadmin' ? <AdminDashboardPage /> : <DashboardPage />;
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
      {/* Quiz candidates: no staff account, their own sign-in. */}
      <Route path="/quiz" element={<CandidateSignInPage />} />
      <Route path="/quiz/start" element={<CandidateStartPage />} />
      <Route path="/quiz/take" element={<CandidateQuizPage />} />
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

        {/* Temporary: one screen built with SakaniUI to evaluate the design
            system. No role restriction, no navigation link, no API calls. */}
        <Route
          path="/design-trial"
          element={
            <Suspense fallback={<Spinner label="Loading trial screen…" />}>
              <SakaniTrialPage />
            </Suspense>
          }
        />

        <Route
          path="/questions"
          element={
            <ProtectedRoute allowedRoles={['examiner', 'moderator']}>
              <QuestionsListPage />
            </ProtectedRoute>
          }
        />
        <Route
          path="/questions/new"
          element={
            <ProtectedRoute allowedRoles={['examiner', 'moderator']}>
              <QuestionEditorPage />
            </ProtectedRoute>
          }
        />
        <Route
          path="/questions/import"
          element={
            <ProtectedRoute allowedRoles={['examiner', 'moderator']}>
              <QuestionImportPage />
            </ProtectedRoute>
          }
        />
        <Route
          path="/questions/:id"
          element={
            <ProtectedRoute allowedRoles={['examiner', 'moderator']}>
              <QuestionEditorPage />
            </ProtectedRoute>
          }
        />

        <Route
          path="/approvals"
          element={
            <ProtectedRoute allowedRoles={['moderator']}>
              <ApprovalQueuePage />
            </ProtectedRoute>
          }
        />

        <Route path="/question-pipeline" element={<Navigate to="/dashboard" replace />} />

        <Route
          path="/question-bank"
          element={
            <ProtectedRoute allowedRoles={['moderator']}>
              <QuestionBankPage />
            </ProtectedRoute>
          }
        />
        <Route
          path="/question-sets"
          element={
            <ProtectedRoute allowedRoles={['moderator']}>
              <QuestionSetsPage />
            </ProtectedRoute>
          }
        />
        <Route
          path="/question-sets/:id"
          element={
            <ProtectedRoute allowedRoles={['moderator']}>
              <QuestionSetPage />
            </ProtectedRoute>
          }
        />

        <Route
          path="/quizzes"
          element={
            <ProtectedRoute allowedRoles={['moderator', 'invigilator']}>
              <QuizzesPage />
            </ProtectedRoute>
          }
        />
        <Route
          path="/quizzes/new"
          element={
            <ProtectedRoute allowedRoles={['moderator']}>
              <QuizFormPage />
            </ProtectedRoute>
          }
        />
        <Route
          path="/quizzes/:id"
          element={
            <ProtectedRoute allowedRoles={['moderator', 'invigilator']}>
              <QuizPage />
            </ProtectedRoute>
          }
        />
        <Route
          path="/quizzes/:id/edit"
          element={
            <ProtectedRoute allowedRoles={['moderator']}>
              <QuizFormPage />
            </ProtectedRoute>
          }
        />

        <Route
          path="/users"
          element={
            <ProtectedRoute allowedRoles={['superadmin']}>
              <UsersPage />
            </ProtectedRoute>
          }
        />
        <Route
          path="/departments"
          element={
            <ProtectedRoute allowedRoles={['superadmin']}>
              <DepartmentPage />
            </ProtectedRoute>
          }
        />

        {/* IT admin console: accounts and organisation only. */}
        <Route
          path="/directorates"
          element={
            <ProtectedRoute allowedRoles={['superadmin']}>
              <DirectoratesPage />
            </ProtectedRoute>
          }
        />
        <Route
          path="/directorates/new"
          element={
            <ProtectedRoute allowedRoles={['superadmin']}>
              <DirectorateFormPage />
            </ProtectedRoute>
          }
        />
        <Route
          path="/directorates/:id/edit"
          element={
            <ProtectedRoute allowedRoles={['superadmin']}>
              <DirectorateFormPage />
            </ProtectedRoute>
          }
        />
        <Route
          path="/job-roles/new"
          element={
            <ProtectedRoute allowedRoles={['superadmin']}>
              <JobRoleFormPage />
            </ProtectedRoute>
          }
        />
        <Route
          path="/job-roles/:id/edit"
          element={
            <ProtectedRoute allowedRoles={['superadmin']}>
              <JobRoleFormPage />
            </ProtectedRoute>
          }
        />
        <Route
          path="/subjects/new"
          element={
            <ProtectedRoute allowedRoles={['superadmin']}>
              <SubjectFormPage />
            </ProtectedRoute>
          }
        />
        <Route
          path="/job-roles"
          element={
            <ProtectedRoute allowedRoles={['superadmin']}>
              <JobRolesPage />
            </ProtectedRoute>
          }
        />
        <Route
          path="/activity"
          element={
            <ProtectedRoute allowedRoles={['superadmin']}>
              <ActivityLogPage />
            </ProtectedRoute>
          }
        />
        <Route
          path="/sign-ins"
          element={
            <ProtectedRoute allowedRoles={['superadmin']}>
              <SignInHistoryPage />
            </ProtectedRoute>
          }
        />
        <Route
          path="/account"
          element={
            <ProtectedRoute allowedRoles={['superadmin']}>
              <AccountPage />
            </ProtectedRoute>
          }
        />
      </Route>

      <Route path="*" element={<NotFoundPage />} />
    </Routes>
  );
}
