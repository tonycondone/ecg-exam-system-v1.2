import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { MemoryRouter } from 'react-router-dom';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { AuthContext } from '@/context/AuthContext';
import type { AuthContextValue } from '@/context/AuthContext';
import type { User, UserRole } from '@/types';
import { QuestionPipeline } from '@/features/questions/QuestionPipeline';

const getQuestionPipeline = vi.fn();
const listQuestions = vi.fn();
const archiveQuestion = vi.fn();
const restoreQuestion = vi.fn();
const approveQuestion = vi.fn();
const rejectQuestion = vi.fn();

vi.mock('@/api/questions', () => ({
  getQuestionPipeline: () => getQuestionPipeline(),
  listQuestions: (...args: unknown[]) => listQuestions(...args),
  archiveQuestion: (id: number) => archiveQuestion(id),
  restoreQuestion: (id: number) => restoreQuestion(id),
  approveQuestion: (id: number) => approveQuestion(id),
  rejectQuestion: (id: number, comment: string) => rejectQuestion(id, comment),
}));

function buildUser(role: UserRole): User {
  return {
    id: 1,
    name: 'Admin',
    email: 'admin@ecg.test',
    staff_id: null,
    role,
    status: 'active',
    locked_at: null,
    failed_login_attempts: 0,
    must_change_password: false,
    two_factor_enabled: true,
    directorate_id: 1,
    created_at: '2026-01-01T00:00:00Z',
    updated_at: '2026-01-01T00:00:00Z',
  };
}

function renderPage(role: UserRole = 'superadmin') {
  const authValue: AuthContextValue = {
    user: buildUser(role),
    isAuthenticated: true,
    isLoading: false,
    login: vi.fn().mockResolvedValue(undefined),
    verifyTwoFactor: vi.fn(),
    logout: vi.fn().mockResolvedValue(undefined),
    changePassword: vi.fn().mockResolvedValue(undefined),
    signIn: vi.fn(),
  };

  const queryClient = new QueryClient({
    defaultOptions: { queries: { retry: false }, mutations: { retry: false } },
  });

  return render(
    <AuthContext.Provider value={authValue}>
      <QueryClientProvider client={queryClient}>
        <MemoryRouter>
          <QuestionPipeline />
        </MemoryRouter>
      </QueryClientProvider>
    </AuthContext.Provider>,
  );
}

const pipelinePayload = {
  counts: { draft: 6, pending: 4, approved: 30, rejected: 2, archived: 1 },
  total: 43,
  samples: { draft: [], pending: [], rejected: [] },
};

const stageQuestion = {
  id: 42,
  directorate_id: 1,
  subject_id: 3,
  subject: { id: 3, name: 'ECG Basics', directorate_id: 1, created_at: '', updated_at: '' },
  created_by: 9,
  author: { name: 'Author One', id: 9 },
  status: 'approved' as const,
  question_text: 'What does the P wave represent?',
  question_type: 'mcq' as const,
  options: null,
  marks: 2,
  difficulty: 'medium' as const,
  submitted_at: null,
  approved_at: null,
  rejected_at: null,
  created_at: '2026-10-01T00:00:00Z',
  updated_at: '2026-10-02T00:00:00Z',
};

beforeEach(() => {
  vi.clearAllMocks();
  getQuestionPipeline.mockResolvedValue(pipelinePayload);
  listQuestions.mockResolvedValue({
    data: [stageQuestion],
    meta: { current_page: 1, last_page: 1, per_page: 25, total: 1 },
  });
});

afterEach(() => {
  vi.restoreAllMocks();
});

describe('QuestionPipeline', () => {
  it('renders the stage counts from the pipeline endpoint', async () => {
    renderPage();

    expect(await screen.findByText('30')).toBeInTheDocument(); // approved tile
    expect(screen.getByText('4')).toBeInTheDocument(); // pending tile
    expect(await screen.findByText(/43 questions in the bank/i)).toBeInTheDocument();
  });

  it('browses a stage and lists its questions', async () => {
    renderPage();

    // The pending stage is selected by default.
    await screen.findByRole('button', { name: /Pending review/i });
    await waitFor(() => {
      expect(listQuestions).toHaveBeenCalledWith(expect.objectContaining({ status: 'pending' }));
    });

    expect(await screen.findByRole('cell', { name: /P wave represent/i })).toBeInTheDocument();
  });

  it('shows the Actions column only for pending questions', async () => {
    const user = userEvent.setup();
    listQuestions.mockResolvedValue({
      data: [{ ...stageQuestion, status: 'approved' }],
      meta: { current_page: 1, last_page: 1, per_page: 25, total: 1 },
    });
    renderPage();

    await user.click(await screen.findByRole('button', { name: /Approved/i }));
    await screen.findByRole('cell', { name: /P wave represent/i });

    expect(screen.queryByRole('columnheader', { name: 'Actions' })).not.toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Question actions' })).not.toBeInTheDocument();
  });

  it('offers only Approve and Reject in the pending dropdown, after Updated', async () => {
    const user = userEvent.setup();
    listQuestions.mockResolvedValue({
      data: [{ ...stageQuestion, status: 'pending' }],
      meta: { current_page: 1, last_page: 1, per_page: 25, total: 1 },
    });
    renderPage();

    await screen.findByRole('cell', { name: /P wave represent/i });
    const headers = screen.getAllByRole('columnheader').map((th) => th.textContent);
    expect(headers.slice(-2)).toEqual(['Updated', 'Actions']);

    await user.click(screen.getByRole('button', { name: 'Question actions' }));
    expect(screen.getAllByRole('menuitem').map((item) => item.textContent)).toEqual(['Approve', 'Reject']);
  });

  it('lets superadmins approve pending questions from the dashboard', async () => {
    const user = userEvent.setup();
    listQuestions.mockResolvedValue({
      data: [{ ...stageQuestion, status: 'pending' }],
      meta: { current_page: 1, last_page: 1, per_page: 25, total: 1 },
    });
    approveQuestion.mockResolvedValue({});
    renderPage();

    await screen.findByRole('cell', { name: /P wave represent/i });
    await user.click(screen.getByRole('button', { name: 'Question actions' }));
    await user.click(screen.getByRole('menuitem', { name: 'Approve' }));

    await waitFor(() => expect(approveQuestion).toHaveBeenCalledWith(42));
  });

  it('gives admins no Approve or Reject on their pending questions', async () => {
    listQuestions.mockResolvedValue({
      data: [{ ...stageQuestion, status: 'pending' }],
      meta: { current_page: 1, last_page: 1, per_page: 25, total: 1 },
    });
    renderPage('admin');

    await screen.findByRole('cell', { name: /P wave represent/i });
    expect(screen.queryByRole('button', { name: 'Question actions' })).not.toBeInTheDocument();
  });

  it('hides archive controls from admins', async () => {
    renderPage('admin');

    await screen.findByRole('button', { name: /Pending review/i });
    await waitFor(() => expect(listQuestions).toHaveBeenCalled());

    // Admins: no row-level Archive/Restore action column at all.
    expect(screen.queryByRole('button', { name: 'Question actions' })).not.toBeInTheDocument();
    expect(screen.queryByRole('button', { name: /^Restore$/i })).not.toBeInTheDocument();
  });
});
