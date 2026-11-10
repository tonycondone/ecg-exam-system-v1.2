import { beforeEach, describe, expect, it, vi } from 'vitest';
import { render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { MemoryRouter } from 'react-router-dom';
import { ExamLabPage } from '@/pages/examLab/ExamLabPage';
import type { LabView } from '@/pages/examLab/ExamLabPage';
import type { Quiz } from '@/types';

const listQuizzes = vi.fn();
const showNewCode = vi.fn();

vi.mock('@/api/quizzes', () => ({
  getExamLab: () =>
    Promise.resolve({
      counts: { open: 1, scheduled: 1, closed_today: 1, closed: 4, all: 6 },
      blocked: [
        { invitation_id: 7, quiz_id: 3, quiz_title: 'Line Technician test', name: 'Esi Appiah' },
      ],
      directorates: [{ id: 2, name: 'Distribution Directorate' }],
    }),
  listQuizzes: (...args: unknown[]) => listQuizzes(...args),
  showNewCode: (...args: unknown[]) => showNewCode(...args),
}));

const soon = (minutes: number) => new Date(Date.now() + minutes * 60_000).toISOString();

const quiz = (extra: Partial<Quiz> = {}): Quiz =>
  ({
    id: 3,
    title: 'Line Technician test',
    question_count: 50,
    duration_minutes: 60,
    directorate: { id: 2, name: 'Distribution Directorate' },
    opens_at: soon(-60),
    closes_at: soon(120),
    status: 'open',
    candidates_count: 40,
    blocked_count: 1,
    results: { started: 37, submitted: 9, passed: 7, average_percent: 70 },
    ...extra,
  }) as Quiz;

function renderLab(view: LabView) {
  render(
    <QueryClientProvider
      client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}
    >
      <MemoryRouter>
        <ExamLabPage view={view} />
      </MemoryRouter>
    </QueryClientProvider>,
  );
}

beforeEach(() => {
  vi.clearAllMocks();
  listQuizzes.mockResolvedValue({
    data: [quiz()],
    meta: { current_page: 1, last_page: 1, per_page: 10, total: 1 },
  });
});

describe('ExamLabPage', () => {
  it('lists open quizzes with how many are sitting, submitted and not started', async () => {
    renderLab('open');

    const row = (await screen.findByRole('link', { name: 'Line Technician test' })).closest(
      'tr',
    ) as HTMLElement;
    expect(within(row).getByText('28')).toBeInTheDocument(); // sitting: 37 started, 9 submitted
    expect(within(row).getByText('1 blocked')).toBeInTheDocument();
    expect(within(row).getByText('Open now')).toBeInTheDocument();
    expect(listQuizzes).toHaveBeenCalledWith(expect.objectContaining({ status: 'open' }));
    expect(screen.getByRole('link', { name: 'Open (1)' })).toHaveAttribute('aria-current', 'page');
  });

  it('warns about a quiz about to close', async () => {
    listQuizzes.mockResolvedValue({
      data: [quiz({ closes_at: soon(18) })],
      meta: { current_page: 1, last_page: 1, per_page: 10, total: 1 },
    });
    renderLab('open');

    expect(await screen.findByText(/Closes in 1[78] min/)).toBeInTheDocument();
  });

  it('shows a blocked candidate a new code from the alert', async () => {
    const user = userEvent.setup();
    vi.spyOn(window, 'confirm').mockReturnValue(true);
    showNewCode.mockResolvedValue('K7PM-Q2XD');
    renderLab('open');

    const alert = (await screen.findByText('Esi Appiah is blocked')).closest(
      '[role="alert"]',
    ) as HTMLElement;
    await user.click(within(alert).getByRole('button', { name: 'Show new code' }));

    await waitFor(() => expect(showNewCode).toHaveBeenCalledWith(3, 7));
    expect(await screen.findByLabelText('Code K7PM-Q2XD')).toBeInTheDocument();
  });

  it('lists quizzes completed today with a link to each session report', async () => {
    listQuizzes.mockResolvedValue({
      data: [
        quiz({
          status: 'closed',
          closes_at: soon(-30),
          results: { started: 18, submitted: 18, passed: 13, average_percent: 68 },
          candidates_count: 20,
        }),
      ],
      meta: { current_page: 1, last_page: 1, per_page: 10, total: 1 },
    });
    renderLab('completed');

    const row = (await screen.findByRole('link', { name: 'Line Technician test' })).closest(
      'tr',
    ) as HTMLElement;
    expect(within(row).getByRole('button', { name: 'Open report' })).toBeInTheDocument();
    expect(listQuizzes).toHaveBeenCalledWith(expect.objectContaining({ status: 'closed_today' }));
    expect(screen.queryByText('Esi Appiah is blocked')).not.toBeInTheDocument();
  });
});
