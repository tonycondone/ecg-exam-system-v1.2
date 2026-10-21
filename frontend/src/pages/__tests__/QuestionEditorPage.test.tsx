import { beforeEach, describe, expect, it, vi } from 'vitest';
import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { MemoryRouter, Route, Routes } from 'react-router-dom';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { AuthContext } from '@/context/AuthContext';
import type { AuthContextValue } from '@/context/AuthContext';
import { QuestionEditorPage } from '@/pages/QuestionEditorPage';
import type { ApiError, Question, User } from '@/types';

const getQuestion = vi.fn();
const updateQuestion = vi.fn();

vi.mock('@/api/questions', () => ({
  getQuestion: (...args: unknown[]) => getQuestion(...args),
  updateQuestion: (...args: unknown[]) => updateQuestion(...args),
  createQuestion: vi.fn(),
  submitQuestionForReview: vi.fn(),
}));
vi.mock('@/features/taxonomy/useTaxonomy', () => ({
  useDirectorates: () => ({ data: [{ id: 2, name: 'Customer Service Directorate' }] }),
  useJobRoles: () => ({ data: [{ id: 3, name: 'Assistant RMO', directorate_id: 2 }], isFetching: false }),
  useSubjects: () => ({ data: [{ id: 3, name: 'General Knowledge', job_role_id: 3 }], isFetching: false }),
}));
vi.mock('@/features/questions/useQuestionPipeline', () => ({
  useArchiveQuestion: () => ({ mutate: vi.fn(), isPending: false, error: null }),
  useRestoreQuestion: () => ({ mutate: vi.fn(), isPending: false, error: null }),
}));

const superadmin = {
  id: 4,
  name: 'CSD Superadmin',
  email: 'csdsuperadmin@test.com',
  staff_id: null,
  role: 'superadmin',
  status: 'active',
  locked_at: null,
  failed_login_attempts: 0,
  must_change_password: false,
  two_factor_enabled: true,
  directorate_id: 2,
  created_at: '2026-01-01T00:00:00Z',
  updated_at: '2026-01-01T00:00:00Z',
} satisfies User;

/** The superadmin's own draft (drafts are only ever opened by their author). */
const draft = {
  id: 52,
  directorate_id: 2,
  job_role_id: 3,
  subject_id: 3,
  created_by: 4,
  author: superadmin,
  status: 'draft',
  question_text: 'Which report best shows where commercial losses are highest?',
  question_type: 'mcq',
  options: [
    { key: 'A', text: 'A staff attendance report' },
    { key: 'B', text: 'Energy supplied versus energy billed per feeder' },
  ],
  correct_answer: 'B',
  difficulty: 'hard',
  explanation: null,
} as Question;

function renderPage() {
  render(
    <AuthContext.Provider value={{ user: superadmin, isAuthenticated: true, isLoading: false } as AuthContextValue}>
      <QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}>
        <MemoryRouter initialEntries={['/questions/52']}>
          <Routes>
            <Route path="/questions/:id" element={<QuestionEditorPage />} />
          </Routes>
        </MemoryRouter>
      </QueryClientProvider>
    </AuthContext.Provider>,
  );
}

beforeEach(() => {
  vi.clearAllMocks();
  getQuestion.mockResolvedValue(draft);
});

describe('QuestionEditorPage', () => {
  it('only saves once something changed, then confirms it', async () => {
    const user = userEvent.setup();
    renderPage();

    await screen.findByDisplayValue(draft.question_text as string);
    const text = screen.getByLabelText('Question text');
    expect(screen.getByRole('button', { name: 'Submit for review' })).toBeInTheDocument();

    const save = screen.getByRole('button', { name: 'Save question' });
    expect(save).toBeDisabled();

    await user.type(text, ' (by district)');
    expect(save).toBeEnabled();

    const saved = { ...draft, question_text: `${draft.question_text} (by district)` };
    updateQuestion.mockResolvedValue(saved);
    getQuestion.mockResolvedValue(saved);
    await user.click(save);

    expect(await screen.findByRole('status')).toHaveTextContent('Changes saved.');
    expect(updateQuestion).toHaveBeenCalledWith(52, expect.objectContaining({ question_text: saved.question_text }));
    expect(screen.getByRole('button', { name: 'Save question' })).toBeDisabled();
  });

  it('shows a refusal that has no field to sit under', async () => {
    const user = userEvent.setup();
    renderPage();
    await screen.findByDisplayValue(draft.question_text as string);

    updateQuestion.mockRejectedValue(
      Object.assign(new Error('You are not allowed to edit this question.'), { status: 403 }) as ApiError,
    );
    await user.type(screen.getByLabelText('Question text'), '!');
    await user.click(screen.getByRole('button', { name: 'Save question' }));

    expect(await screen.findByText('Not saved: You are not allowed to edit this question.')).toHaveAttribute('role', 'alert');
  });
});
