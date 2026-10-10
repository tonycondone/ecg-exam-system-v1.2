import { describe, expect, it, vi, beforeEach, afterEach } from 'vitest';
import { act, render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { MemoryRouter } from 'react-router-dom';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { NewExamPage } from '@/pages/NewExamPage';
import type { TrainingProgram } from '@/types';

const createExam = vi.fn();
const listTrainingPrograms = vi.fn();

vi.mock('@/features/exams/useExams', () => ({
  useCreateExam: () => ({
    mutate: (payload: unknown, handlers?: { onSuccess?: (v: unknown) => void; onError?: (e: unknown) => void }) =>
      createExam(payload, handlers),
    isPending: false,
    isError: false,
    error: null,
  }),
}));

vi.mock('@/api/programs', () => ({
  listTrainingPrograms: () => listTrainingPrograms(),
}));

function buildProgram(overrides: Partial<TrainingProgram> = {}): TrainingProgram {
  return {
    id: 2,
    directorate_id: 1,
    name: 'Cardiology Fundamentals',
    description: null,
    created_at: '2026-09-01T00:00:00Z',
    updated_at: '2026-09-01T00:00:00Z',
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
        <NewExamPage />
      </MemoryRouter>
    </QueryClientProvider>,
  );
}

beforeEach(() => {
  vi.clearAllMocks();
  listTrainingPrograms.mockResolvedValue([buildProgram()]);
});

afterEach(() => {
  vi.restoreAllMocks();
});

describe('NewExamPage', () => {
  it('validates required fields before submitting', async () => {
    const user = userEvent.setup();
    renderPage();

    await user.click(await screen.findByRole('button', { name: /create exam/i }));

    await waitFor(() => {
      expect(screen.getByText(/Training program is required/i)).toBeInTheDocument();
      expect(screen.getByText(/Name is required/i)).toBeInTheDocument();
    });
    expect(createExam).not.toHaveBeenCalled();
  });

  it('submits the backend contract fields with sensible defaults', async () => {
    const user = userEvent.setup();
    renderPage();

    // Wait for the programs query to materialise the <option> before selecting.
    await screen.findByRole('option', { name: /Cardiology Fundamentals/i });
    await user.selectOptions(
      await screen.findByLabelText(/training program/i),
      String(buildProgram().id),
    );
    await user.type(screen.getByLabelText(/exam name/i), 'ECG Basics November');
    await user.click(screen.getByRole('button', { name: /create exam/i }));

    await waitFor(() => {
      expect(createExam).toHaveBeenCalledWith(
        expect.objectContaining({
          training_program_id: 2,
          name: 'ECG Basics November',
          duration_minutes: 60,
          pass_mark: 50,
          scheduled_at: undefined,
        }),
        expect.anything(),
      );
    });
  });

  it('maps backend 422 field errors back onto the form', async () => {
    const user = userEvent.setup();
    renderPage();

    await screen.findByRole('option', { name: /Cardiology Fundamentals/i });
    await user.selectOptions(await screen.findByLabelText(/training program/i), '2');
    await user.type(screen.getByLabelText(/exam name/i), 'Duplicate');
    await user.click(screen.getByRole('button', { name: /create exam/i }));

    const handlers = createExam.mock.calls[createExam.mock.calls.length - 1]?.[1];
    act(() => {
      handlers?.onError?.(
        Object.assign(new Error('The given data was invalid.'), {
          status: 422,
          errors: {
            scheduled_at: ['The scheduled at must be a valid date.'],
          },
        }),
      );
    });

    await waitFor(() => {
      expect(screen.getByText(/scheduled at must be a valid date/i)).toBeInTheDocument();
    });
  });
});
