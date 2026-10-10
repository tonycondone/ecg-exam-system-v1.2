import { Navigate, Route, Routes } from 'react-router-dom';
import { AppLayout } from '@/components/AppLayout';
import { ProtectedRoute } from '@/components/ProtectedRoute';
import { LoginPage } from '@/pages/LoginPage';
import { DashboardPage } from '@/pages/DashboardPage';
import { QuestionsListPage } from '@/pages/QuestionsListPage';
import { QuestionEditorPage } from '@/pages/QuestionEditorPage';
import { ApprovalQueuePage } from '@/pages/ApprovalQueuePage';
import { QuestionBankPage } from '@/pages/QuestionBankPage';
import { QuestionBankPipelinePage } from '@/pages/QuestionBankPipelinePage';
import { ExamBlueprintBuilderPage } from '@/pages/ExamBlueprintBuilderPage';
import { ExamGenerationPage } from '@/pages/ExamGenerationPage';
import { CandidateExamsPage } from '@/pages/CandidateExamsPage';
import { ExamTakingPage } from '@/pages/ExamTakingPage';
import { ExamResultsPage } from '@/pages/ExamResultsPage';
import { ExamsPage } from '@/pages/ExamsPage';
import { NewExamPage } from '@/pages/NewExamPage';
import { UsersPage } from '@/pages/UsersPage';
import { DirectoratesPage } from '@/pages/DirectoratesPage';
import { DepartmentPage } from '@/pages/DepartmentPage';
import { UnauthorizedPage } from '@/pages/UnauthorizedPage';
import { NotFoundPage } from '@/pages/NotFoundPage';

/**
 * Central route table. Role-based guarding is applied per-route via
 * `ProtectedRoute`'s `allowedRoles` prop, matching the backend's
 * authorization rules:
 *  - it-admin: full access, exclusive access to Users/Directorates.
 *  - admin / superadmin: manage questions, approvals, exams.
 *  - candidate: take exams, view own results.
 */
export function AppRoutes() {
  return (
    <Routes>
      <Route path="/login" element={<LoginPage />} />
      <Route path="/unauthorized" element={<UnauthorizedPage />} />

      <Route
        element={
          <ProtectedRoute>
            <AppLayout />
          </ProtectedRoute>
        }
      >
        <Route path="/" element={<Navigate to="/dashboard" replace />} />
        <Route path="/dashboard" element={<DashboardPage />} />

        <Route
          path="/questions"
          element={
            <ProtectedRoute allowedRoles={['admin', 'superadmin', 'it-admin']}>
              <QuestionsListPage />
            </ProtectedRoute>
          }
        />
        <Route
          path="/questions/new"
          element={
            <ProtectedRoute allowedRoles={['admin', 'superadmin', 'it-admin']}>
              <QuestionEditorPage />
            </ProtectedRoute>
          }
        />
        <Route
          path="/questions/:id"
          element={
            <ProtectedRoute allowedRoles={['admin', 'superadmin', 'it-admin']}>
              <QuestionEditorPage />
            </ProtectedRoute>
          }
        />

        <Route
          path="/approvals"
          element={
            <ProtectedRoute allowedRoles={['admin', 'superadmin', 'it-admin']}>
              <ApprovalQueuePage />
            </ProtectedRoute>
          }
        />

        <Route
          path="/question-pipeline"
          element={
            <ProtectedRoute allowedRoles={['admin', 'superadmin', 'it-admin']}>
              <QuestionBankPipelinePage />
            </ProtectedRoute>
          }
        />

        <Route path="/question-bank" element={<QuestionBankPage />} />

        <Route
          path="/exam-blueprints"
          element={
            <ProtectedRoute allowedRoles={['admin', 'superadmin', 'it-admin']}>
              <ExamBlueprintBuilderPage />
            </ProtectedRoute>
          }
        />
        <Route
          path="/exam-generation"
          element={
            <ProtectedRoute allowedRoles={['admin', 'superadmin', 'it-admin']}>
              <ExamGenerationPage />
            </ProtectedRoute>
          }
        />

        <Route
          path="/exams"
          element={
            <ProtectedRoute allowedRoles={['admin', 'superadmin', 'it-admin']}>
              <ExamsPage />
            </ProtectedRoute>
          }
        />
        <Route
          path="/exams/new"
          element={
            <ProtectedRoute allowedRoles={['admin', 'superadmin', 'it-admin']}>
              <NewExamPage />
            </ProtectedRoute>
          }
        />

        <Route
          path="/my-exams"
          element={
            <ProtectedRoute allowedRoles={['candidate']}>
              <CandidateExamsPage />
            </ProtectedRoute>
          }
        />
        <Route
          path="/exams/:examId/take"
          element={
            <ProtectedRoute allowedRoles={['candidate']}>
              <ExamTakingPage />
            </ProtectedRoute>
          }
        />
        <Route
          path="/exams/:examId/results"
          element={
            <ProtectedRoute allowedRoles={['candidate']}>
              <ExamResultsPage />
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

        <Route
          path="/directorates"
          element={
            <ProtectedRoute allowedRoles={['it-admin']}>
              <DirectoratesPage />
            </ProtectedRoute>
          }
        />
      </Route>

      <Route path="*" element={<NotFoundPage />} />
    </Routes>
  );
}
