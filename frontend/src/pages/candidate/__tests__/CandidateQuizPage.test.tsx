import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { MemoryRouter, Route, Routes } from 'react-router-dom';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { CandidateQuizPage } from '@/pages/candidate/CandidateQuizPage';
import type { CandidateAttempt } from '@/types';

const getAttempt = vi.fn();
const saveAnswer = vi.fn();

vi.mock('@/api/candidate', () => ({
  getAttempt: () => getAttempt(),
  saveAnswer: (...args: unknown[]) => saveAnswer(...args),
}));

const base = Date.parse('2026-11-02T09:00:00Z');

function attempt(overrides: Partial<CandidateAttempt['attempt']> = {}): CandidateAttempt {
  return {
    quiz: { title: 'Lineman recruitment', duration_minutes: 60 },
    attempt: {
      started_at: '2026-11-02T09:00:00Z',
      deadline_at: '2026-11-02T10:00:00Z',
      submitted_at: null,
      server_now: '2026-11-02T09:10:00Z',
      ...overrides,
    },
    questions: [
      {
        position: 1,
        question_text: 'Which colour is the earth conductor?',
        question_type: 'mcq',
        options: [
          { key: 'A', text: 'Red' },
          { key: 'B', text: 'Green and yellow' },
        ],
        answer: null,
        change_number: 0,
      },
      {
        position: 2,
        question_text: 'An 11 kV line can be worked on live.',
        question_type: 'true_false',
        options: [
          { key: 'true', text: 'True' },
          { key: 'false', text: 'False' },
        ],
        answer: 'false',
        change_number: 3,
      },
    ],
  };
}

function renderPage() {
  render(
    <QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}>
      <MemoryRouter initialEntries={['/quiz/take']}>
        <Routes>
          <Route path="/quiz/take" element={<CandidateQuizPage />} />
          <Route path="/quiz" element={<p>Sign-in page</p>} />
          <Route path="/quiz/start" element={<p>Start page</p>} />
        </Routes>
      </MemoryRouter>
    </QueryClientProvider>,
  );
}

beforeEach(() => {
  vi.clearAllMocks();
  localStorage.clear();
  // The computer's clock is 10 minutes slow: the countdown must follow the server.
  vi.useFakeTimers({ shouldAdvanceTime: true, now: base });
  saveAnswer.mockImplementation((position: number, answer: string | null, change: number) =>
    Promise.resolve({ position, answer, change_number: change, ignored: false }),
  );
});

afterEach(() => {
  vi.useRealTimers();
});

describe('CandidateQuizPage', () => {
  it('lists every question with saved answers and the time left on the server clock', async () => {
    getAttempt.mockResolvedValue(attempt());
    renderPage();

    expect(await screen.findByText('Which colour is the earth conductor?')).toBeInTheDocument();
    expect(screen.getByText('An 11 kV line can be worked on live.')).toBeInTheDocument();
    expect(screen.getByLabelText('False')).toBeChecked();
    expect(screen.getByText(/1 of 2 answered/)).toBeInTheDocument();
    expect(screen.getByText('50:00')).toBeInTheDocument();
  });

  it('saves an answer the moment it is chosen, numbering the change', async () => {
    const user = userEvent.setup({ advanceTimers: vi.advanceTimersByTime });
    getAttempt.mockResolvedValue(attempt());
    renderPage();

    await user.click(await screen.findByLabelText(/Green and yellow/));
    await waitFor(() => expect(saveAnswer).toHaveBeenCalledWith(1, 'B', 1));
    await user.click(screen.getByLabelText('True'));
    await waitFor(() => expect(saveAnswer).toHaveBeenCalledWith(2, 'true', 4));

    expect(await screen.findByText('All answers saved')).toBeInTheDocument();
    expect(screen.getByText(/2 of 2 answered/)).toBeInTheDocument();
  });

  it('keeps an answer that could not be sent and retries it', async () => {
    const user = userEvent.setup({ advanceTimers: vi.advanceTimersByTime });
    getAttempt.mockResolvedValue(attempt());
    saveAnswer.mockRejectedValueOnce(Object.assign(new Error('Network Error'), { status: undefined }));
    renderPage();

    await user.click(await screen.findByLabelText(/Red/));
    expect(await screen.findByText(/Not saved yet/)).toBeInTheDocument();
    expect(JSON.parse(localStorage.getItem('quiz-unsaved:2026-11-02T09:00:00Z') ?? '[]')).toEqual([[1, { answer: 'A', change: 1 }]]);

    await vi.advanceTimersByTimeAsync(3000);
    expect(await screen.findByText('All answers saved')).toBeInTheDocument();
    expect(saveAnswer).toHaveBeenCalledTimes(2);
    expect(localStorage.getItem('quiz-unsaved:2026-11-02T09:00:00Z')).toBeNull();
  });

  it('sends answers left unsent before a reload', async () => {
    localStorage.setItem('quiz-unsaved:2026-11-02T09:00:00Z', JSON.stringify([[1, { answer: 'B', change: 2 }]]));
    getAttempt.mockResolvedValue(attempt());
    renderPage();

    expect(await screen.findByLabelText(/Green and yellow/)).toBeChecked();
    await waitFor(() => expect(saveAnswer).toHaveBeenCalledWith(1, 'B', 2));
  });

  it('locks the answers when the time is up', async () => {
    getAttempt.mockResolvedValue(attempt({ server_now: '2026-11-02T09:59:58Z' }));
    renderPage();

    const question = (await screen.findByText('Which colour is the earth conductor?')).closest('li') as HTMLElement;
    expect(within(question).getByLabelText(/Red/)).toBeEnabled();

    await vi.advanceTimersByTimeAsync(3000);
    expect(await screen.findByText("Time's up")).toBeInTheDocument();
    expect(within(question).getByLabelText(/Red/)).toBeDisabled();
    expect(screen.getAllByText('Time is up. Your answers are saved.').length).toBeGreaterThan(0);
  });

  it('goes back to sign in when signed in on another computer', async () => {
    const user = userEvent.setup({ advanceTimers: vi.advanceTimersByTime });
    getAttempt.mockResolvedValue(attempt());
    saveAnswer.mockRejectedValue({ status: 401, code: 'signed_in_elsewhere', message: 'You signed in on another computer.' });
    renderPage();

    await user.click(await screen.findByLabelText(/Red/));
    expect(await screen.findByText('Sign-in page')).toBeInTheDocument();
  });
});
