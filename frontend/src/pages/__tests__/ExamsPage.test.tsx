import { describe, expect, it, vi, beforeEach, afterEach } from 'vitest';
import { render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { MemoryRouter } from 'react-router-dom';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { ExamsPage } from '@/pages/ExamsPage';
import type { ExamSummary } from '@/types';

const listExams = vi.fn();
const publishExam = vi.fn();
const getExamResults = vi.fn();

vi.mock('@/api/exams', () => ({
  listExams: (...args: unknown[]) => listExams(...args),
  publishExam: (...args: unknown[]) => publishExam(...args),
  getExamResults: (...args: unknown[]) => getExamResults(...args),
}));

function buildExam(overrides: Partial<ExamSummary> = {}): ExamSummary {
  return {
    id: 1,
    directorate_id: 1,
    job_role_id: 1,
    training_program_id: 1,
    cohort_id: null,
    name: 'ECG Basics October',
    title: 'ECG Basics October',
    duration_minutes: 60,
    pass_mark: 50,
    pass_mark_percentage: 50,
    status: 'draft',
    scheduled_at: null,
    starts_at: null,
    ends_at: null,
    created_by: 1,
    question_count: 5,
    created_at: '2026-10-01T10:00:00Z',
    updated_at: '2026-10-01T10:00:00Z',
    ...overrides,
  };
}

function renderPage() {
  const queryClient = new QueryClient({
    defaultOptions: { queries: { retry: false }, mutations: { retry: false } },
  });

  return render(
    <QueryClientProvider client={queryClient}>
      <MemoryRouter>
        <ExamsPage />
      </MemoryRouter>
    </QueryClientProvider>,
  );
}

beforeEach(() => {
  vi.clearAllMocks();
  listExams.mockResolvedValue({
    data: [buildExam()],
    meta: { current_page: 1, last_page: 1, per_page: 50, total: 1 },
  });
  getExamResults.mockResolvedValue({
    exam: buildExam(),
    summary: {
      total_attempts: 4,
      passed: 3,
      failed: 1,
      average_score: 7.2,
      average_percentage: 72.4,
    },
    attempts: [],
  });
});

afterEach(() => {
  vi.restoreAllMocks();
});

describe('ExamsPage', () => {
  it('renders the exam list from the backend', async () => {
    renderPage();

    expect(await screen.findByRole('cell', { name: /ECG Basics October/ })).toBeInTheDocument();
    expect(screen.getByRole('cell', { name: '5' })).toBeInTheDocument();
    expect(screen.getByText('draft')).toBeInTheDocument();
  });

  it('shows the empty state when there are no exams', async () => {
    listExams.mockResolvedValue({
      data: [],
      meta: { current_page: 1, last_page: 1, per_page: 50, total: 0 },
    });
    renderPage();

    expect(
      await screen.findByText(/No exams yet/i),
    ).toBeInTheDocument();
  });

  it('publishes a draft exam and shows the refreshed published badge', async () => {
    const user = userEvent.setup();

    publishExam.mockImplementation(async (id: number) => {
      listExams.mockResolvedValue({
        data: [buildExam({ id, status: 'published' })],
        meta: { current_page: 1, last_page: 1, per_page: 50, total: 1 },
      });
      return buildExam({ id, status: 'published' });
    });

    renderPage();

    await user.click(await screen.findByRole('button', { name: /publish/i }));

    await waitFor(() => {
      expect(publishExam).toHaveBeenCalledWith(1);
    });

    expect(await screen.findByText('published')).toBeInTheDocument();
  });

  it('keeps Publish disabled for non-draft exams', async () => {
    listExams.mockResolvedValue({
      data: [buildExam({ status: 'published' })],
      meta: { current_page: 1, last_page: 1, per_page: 50, total: 1 },
    });
    const user = userEvent.setup();
    renderPage();

    const publishButton = await screen.findByRole('button', { name: /publish/i });
    expect(publishButton).toBeDisabled();

    // Clicking through the disabled button must not fire the mutation.
    await user.click(publishButton);
    expect(publishExam).not.toHaveBeenCalled();
  });

  it('renders the 422 no-questions publish error from the backend', async () => {
    const user = userEvent.setup();

    publishExam.mockRejectedValue(
      Object.assign(new Error('Cannot publish an exam with no questions.'), {
        status: 422,
        errors: {},
      }),
    );

    renderPage();

    await user.click(await screen.findByRole('button', { name: /publish/i }));

    await waitFor(() => {
      const alertTexts = screen
        .queryAllByRole('alert')
        .map((el) => el.textContent ?? '')
        .join(' ');
      expect(alertTexts).toMatch(/Cannot publish an exam with no questions/i);
    });
  });

  it('opens the results modal and renders the summary payload', async () => {
    const user = userEvent.setup();
    renderPage();

    await user.click(await screen.findByRole('button', { name: /results/i }));

    // The summary rows live inside the dialog (Modal renders ui5-dialog,
    // which in jsdom surfaces headerText via accessors rather than text).
    const dialog = await screen.findByTestId('modal-dialog');
    await waitFor(() => {
      expect(dialog.textContent).toContain('72.4%');
    });
    expect(dialog.textContent).toContain('Average score');
    expect(dialog.textContent).toContain('Average %');
  });
});
