import { beforeEach, describe, expect, it, vi } from 'vitest';
import { render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { MemoryRouter, Route, Routes } from 'react-router-dom';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { CandidateSignInPage, CandidateStartPage } from '@/pages/candidate/CandidatePages';
import { isCandidatePath } from '@/api/client';
import type { CandidateSession } from '@/types';

const candidateSignIn = vi.fn();
const getCandidateSession = vi.fn();
const startAttempt = vi.fn();

vi.mock('@/api/candidate', () => ({
  candidateSignIn: (...args: unknown[]) => candidateSignIn(...args),
  getCandidateSession: () => getCandidateSession(),
  candidateSignOut: vi.fn().mockResolvedValue(undefined),
  startAttempt: () => startAttempt(),
}));

const session: CandidateSession = {
  candidate: { name: 'Ama Mensah', email: 'ama@example.com' },
  quiz: {
    title: 'Lineman recruitment',
    job_role: 'Lineman',
    instructions: 'Answer every question.',
    opens_at: '2026-11-02T09:00:00Z',
    closes_at: '2026-11-02T11:00:00Z',
    duration_minutes: 90,
    question_count: 50,
    pass_mark_percent: 80,
    status: 'open',
  },
  attempt: { state: 'not_started', deadline_at: null },
  result: null,
};

function renderAt(path: string) {
  render(
    <QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}>
      <MemoryRouter initialEntries={[path]}>
        <Routes>
          <Route path="/quiz" element={<CandidateSignInPage />} />
          <Route path="/quiz/start" element={<CandidateStartPage />} />
          <Route path="/quiz/take" element={<p>Questions page</p>} />
        </Routes>
      </MemoryRouter>
    </QueryClientProvider>,
  );
}

beforeEach(() => {
  vi.clearAllMocks();
});

describe('candidate quiz pages', () => {
  it('signs in with email and code, then shows the quiz', async () => {
    const user = userEvent.setup();
    candidateSignIn.mockResolvedValue(session);
    getCandidateSession.mockResolvedValue(session);
    renderAt('/quiz');

    await user.type(screen.getByLabelText(/Email/), 'ama@example.com');
    await user.type(screen.getByLabelText(/Access code/), 'k7pm-q2xd');
    expect(screen.getByLabelText(/Access code/)).toHaveValue('K7PM-Q2XD');
    await user.click(screen.getByRole('button', { name: 'Sign in' }));

    await waitFor(() => expect(candidateSignIn).toHaveBeenCalledWith('ama@example.com', 'K7PM-Q2XD'));
    expect(await screen.findByRole('heading', { name: 'Lineman recruitment' })).toBeInTheDocument();
    expect(screen.getByText('Welcome, Ama Mensah.')).toBeInTheDocument();
    expect(screen.getByText('1 hour 30 minutes, from when you start')).toBeInTheDocument();
    expect(screen.getByText('Answer every question.')).toBeInTheDocument();
  });

  it("shows the server's reason when sign-in is refused", async () => {
    const user = userEvent.setup();
    candidateSignIn.mockRejectedValue({
      message: 'The given data was invalid.',
      errors: { code: ['Too many wrong codes. Ask the exam moderator to send you a new code.'] },
    });
    renderAt('/quiz');

    await user.type(screen.getByLabelText(/Email/), 'ama@example.com');
    await user.type(screen.getByLabelText(/Access code/), 'AAAA-BBBB');
    await user.click(screen.getByRole('button', { name: 'Sign in' }));

    expect(await screen.findByRole('alert')).toHaveTextContent('Too many wrong codes');
  });

  it('sends a candidate signed in elsewhere back to sign in, saying why', async () => {
    getCandidateSession.mockRejectedValue({
      message: 'You signed in on another computer, so you were signed out here. Sign in again to continue on this one.',
      code: 'signed_in_elsewhere',
      status: 401,
    });
    renderAt('/quiz/start');

    expect(await screen.findByText(/You signed in on another computer/)).toHaveClass('notice', 'info');
    expect(screen.getByRole('button', { name: 'Sign in' })).toBeInTheDocument();
  });

  it('starts the quiz, or continues one already started', async () => {
    const user = userEvent.setup();
    getCandidateSession.mockResolvedValue({ ...session, attempt: { state: 'in_progress', deadline_at: '2026-11-02T10:30:00Z' } });
    startAttempt.mockResolvedValue({});
    renderAt('/quiz/start');

    await user.click(await screen.findByRole('button', { name: 'Continue quiz' }));

    expect(startAttempt).toHaveBeenCalled();
    expect(await screen.findByText('Questions page')).toBeInTheDocument();
  });

  it('tells candidate pages apart from the staff quiz pages', () => {
    expect(isCandidatePath('/quiz')).toBe(true);
    expect(isCandidatePath('/quiz/start')).toBe(true);
    expect(isCandidatePath('/quizzes')).toBe(false);
    expect(isCandidatePath('/quizzes/3')).toBe(false);
  });
});
