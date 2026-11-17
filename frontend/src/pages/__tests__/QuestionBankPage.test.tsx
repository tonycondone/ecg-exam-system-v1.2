import { beforeEach, describe, expect, it, vi } from 'vitest';
import { render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { MemoryRouter } from 'react-router-dom';
import { AuthContext } from '@/context/AuthContext';
import type { AuthContextValue } from '@/context/AuthContext';
import { QuestionBankPage } from '@/pages/QuestionBankPage';
import type { User } from '@/types';

const listQuestions = vi.fn();

vi.mock('@/api/questions', () => ({
  listQuestions: (...args: unknown[]) => listQuestions(...args),
}));
vi.mock('@/features/taxonomy/useTaxonomy', () => ({
  useJobRoles: () => ({ data: [{ id: 7, name: 'Lineman', directorate_id: 2 }] }),
  useSubjects: () => ({ data: [{ id: 11, name: 'Safety', job_role_id: 7 }] }),
}));

const moderator = {
  id: 2,
  name: 'Ama Owusu',
  email: 'ama@ecg.test',
  staff_id: null,
  role: 'moderator',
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
    <AuthContext.Provider value={{ user: moderator, isAuthenticated: true, isLoading: false } as AuthContextValue}>
      <QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}>
        <MemoryRouter>
          <QuestionBankPage />
        </MemoryRouter>
      </QueryClientProvider>
    </AuthContext.Provider>,
  );
}

const lastQuery = () => {
  const calls = listQuestions.mock.calls;
  return calls[calls.length - 1]?.[0];
};

beforeEach(() => {
  vi.clearAllMocks();
  listQuestions.mockResolvedValue({
    data: [],
    meta: { current_page: 1, last_page: 1, per_page: 25, total: 0 },
  });
});

describe('QuestionBankPage', () => {
  it('narrows the approved bank by job role and subject', async () => {
    const user = userEvent.setup();
    renderPage();

    await waitFor(() => expect(listQuestions).toHaveBeenCalled());
    expect(lastQuery()).toMatchObject({ status: 'approved' });

    await user.selectOptions(screen.getByLabelText('Job role'), '7');
    await waitFor(() => expect(lastQuery()).toMatchObject({ job_role_id: 7 }));

    await user.selectOptions(await screen.findByLabelText('Subject'), '11');
    await waitFor(() => expect(lastQuery()).toMatchObject({ job_role_id: 7, subject_id: 11 }));
  });

  it('clears the subject when the job role changes', async () => {
    const user = userEvent.setup();
    renderPage();

    await user.selectOptions(await screen.findByLabelText('Job role'), '7');
    await user.selectOptions(await screen.findByLabelText('Subject'), '11');
    await waitFor(() => expect(lastQuery()).toMatchObject({ subject_id: 11 }));

    await user.selectOptions(screen.getByLabelText('Job role'), '');
    await waitFor(() => expect(lastQuery()).not.toMatchObject({ subject_id: 11 }));
    expect(screen.getByLabelText('Subject')).toBeDisabled();
  });
});
