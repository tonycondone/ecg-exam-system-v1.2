import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { MemoryRouter } from 'react-router-dom';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { AuthContext } from '@/context/AuthContext';
import type { AuthContextValue } from '@/context/AuthContext';
import type { User, UserRole } from '@/types';
import { QuestionBankPipelinePage } from '@/pages/QuestionBankPipelinePage';

const getQuestionPipeline = vi.fn();
const listQuestions = vi.fn();
const archiveQuestion = vi.fn();
const restoreQuestion = vi.fn();

vi.mock('@/api/questions', () => ({
  getQuestionPipeline: () => getQuestionPipeline(),
  listQuestions: (...args: unknown[]) => listQuestions(...args),
  archiveQuestion: (id: number) => archiveQuestion(id),
  restoreQuestion: (id: number) => restoreQuestion(id),
}));

function buildUser(role: UserRole): User {
  return {
    id: 1,
    name: 'Admin',
    email: 'admin@ecg.test',
    role,
    status: 'active',
    directorate_id: 1,
    job_role_id: null,
    training_program_id: null,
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
    logout: vi.fn().mockResolvedValue(undefined),
  };

  const queryClient = new QueryClient({
    defaultOptions: { queries: { retry: false }, mutations: { retry: false } },
  });

  return render(
    <AuthContext.Provider value={authValue}>
      <QueryClientProvider client={queryClient}>
        <MemoryRouter>
          <QuestionBankPipelinePage />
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
  job_role_id: 1,
  training_program_id: 1,
  subject_id: 3,
  subject: { id: 3, name: 'ECG Basics', directorate_id: 1, created_at: '', updated_at: '' },
  topic_id: 2,
  topic: null,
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

describe('QuestionBankPipelinePage', () => {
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

  it('offers Archive for approved questions and archives after confirmation', async () => {
    const user = userEvent.setup();
    listQuestions.mockResolvedValue({
      data: [{ ...stageQuestion, status: 'approved' }],
      meta: { current_page: 1, last_page: 1, per_page: 25, total: 1 },
    });
    archiveQuestion.mockResolvedValue(stageQuestion);
    // The archived stage has 1 item; matching the payload avoids ambiguity
    // between table rows and stage tiles when picking the button.
    renderPage();

    await user.click(await screen.findByRole('button', { name: /Approved/i }));

    // The row-level Archive button (variant danger) vs. tile buttons.
    await screen.findByRole('cell', { name: /P wave represent/i });
    const archiveButtons = screen
      .getAllByRole('button', { name: /Archive/i })
      .filter((btn) => btn.closest('td') !== null);
    expect(archiveButtons.length).toBeGreaterThanOrEqual(1);
    await user.click(archiveButtons[0]);

    // Confirm inside the modal.
    const dialog = await screen.findByTestId('modal-dialog');
    await user.click(within(dialog).getByRole('button', { name: /^(Archive|Yes)/ }));

    await waitFor(() => {
      expect(archiveQuestion).toHaveBeenCalledWith(42);
    });
  });

  it('hides archive controls from users without rights (candidate)', async () => {
    renderPage('candidate');

    await screen.findByRole('button', { name: /Pending review/i });
    await waitFor(() => expect(listQuestions).toHaveBeenCalled());

    // Candidate: no row-level Archive/Restore action column at all.
    expect(screen.queryByRole('columnheader', { name: /Actions/i })).not.toBeInTheDocument();
    expect(screen.queryByRole('button', { name: /^Restore$/i })).not.toBeInTheDocument();
  });
});
