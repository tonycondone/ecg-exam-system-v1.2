import { beforeEach, describe, expect, it, vi } from 'vitest';
import { render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { MemoryRouter, Route, Routes } from 'react-router-dom';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { AuthContext } from '@/context/AuthContext';
import type { AuthContextValue } from '@/context/AuthContext';
import { QuestionSetsPage } from '@/pages/QuestionSetsPage';
import type { User } from '@/types';

const drawQuestionSet = vi.fn();
const getAvailableForSet = vi.fn();

vi.mock('@/api/questions', () => ({
  drawQuestionSet: (...args: unknown[]) => drawQuestionSet(...args),
  getAvailableForSet: (...args: unknown[]) => getAvailableForSet(...args),
  listQuestionSets: () => Promise.resolve({ data: [], meta: { current_page: 1, last_page: 1, per_page: 10, total: 0 } }),
  getQuestionSet: vi.fn(),
  downloadQuestionSet: vi.fn(),
}));
vi.mock('@/features/taxonomy/useTaxonomy', () => ({
  useJobRoles: () => ({ data: [{ id: 7, name: 'Lineman', directorate_id: 2 }], isLoading: false }),
  useSubjects: () => ({ data: [] }),
}));

const superadmin = {
  id: 1,
  name: 'Ama Owusu',
  email: 'ama@ecg.test',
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

function renderPage() {
  render(
    <AuthContext.Provider value={{ user: superadmin, isAuthenticated: true, isLoading: false } as AuthContextValue}>
      <QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}>
        <MemoryRouter initialEntries={['/question-sets']}>
          <Routes>
            <Route path="/question-sets" element={<QuestionSetsPage />} />
            <Route path="/question-sets/:id" element={<p>Set page</p>} />
          </Routes>
        </MemoryRouter>
      </QueryClientProvider>
    </AuthContext.Provider>,
  );
}

beforeEach(() => {
  vi.clearAllMocks();
  getAvailableForSet.mockResolvedValue({ easy: 42, medium: 20, hard: 9 });
});

describe('QuestionSetsPage', () => {
  it('draws a set by difficulty: 30 easy, 15 medium, 5 hard', async () => {
    const user = userEvent.setup();
    drawQuestionSet.mockResolvedValue({ id: 12 });
    renderPage();

    await user.selectOptions(screen.getByLabelText('Job role'), '7');
    expect(await screen.findByText('42 approved')).toBeInTheDocument();
    expect(screen.getByText('9 approved')).toBeInTheDocument();

    await user.type(screen.getByLabelText('Easy'), '30');
    await user.type(screen.getByLabelText('Medium'), '15');
    await user.type(screen.getByLabelText('Hard'), '5');
    expect(screen.getByText(/Total:/)).toHaveTextContent('Total: 50 questions');

    await user.click(screen.getByRole('button', { name: 'Draw set' }));

    await waitFor(() =>
      expect(drawQuestionSet.mock.calls[0][0]).toEqual({
        job_role_id: 7,
        subject_id: null,
        counts: { easy: 30, medium: 15, hard: 5 },
      }),
    );
    expect(await screen.findByText('Set page')).toBeInTheDocument();
  });

  it('flags a difficulty that asks for more than the bank holds', async () => {
    const user = userEvent.setup();
    renderPage();

    await user.selectOptions(screen.getByLabelText('Job role'), '7');
    await screen.findByText('9 approved');
    await user.type(screen.getByLabelText('Hard'), '12');

    expect(screen.getByText('Only 9 approved')).toBeInTheDocument();
    expect(screen.getByLabelText('Hard')).toHaveAttribute('aria-invalid', 'true');
    expect(screen.getByRole('button', { name: 'Draw set' })).toBeDisabled();
  });

  it('needs at least one question', async () => {
    const user = userEvent.setup();
    renderPage();

    await user.selectOptions(screen.getByLabelText('Job role'), '7');
    await screen.findByText('42 approved');
    expect(screen.getByRole('button', { name: 'Draw set' })).toBeDisabled();
  });
});
