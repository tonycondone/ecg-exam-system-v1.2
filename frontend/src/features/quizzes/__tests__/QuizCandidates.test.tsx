import { beforeEach, describe, expect, it, vi } from 'vitest';
import { render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { QuizCandidates } from '@/features/quizzes/QuizCandidates';
import type { CandidatePreview, Quiz, QuizCandidate } from '@/types';

const listQuizCandidates = vi.fn();
const previewCandidates = vi.fn();
const addCandidates = vi.fn();
const removeCandidate = vi.fn();

vi.mock('@/api/quizzes', () => ({
  listQuizCandidates: (...args: unknown[]) => listQuizCandidates(...args),
  previewCandidates: (...args: unknown[]) => previewCandidates(...args),
  addCandidates: (...args: unknown[]) => addCandidates(...args),
  removeCandidate: (...args: unknown[]) => removeCandidate(...args),
  downloadCandidateTemplate: vi.fn(),
}));

const quiz = { id: 5, status: 'scheduled', candidates_count: 2 } as Quiz;

const listed = (name: string, extra: Partial<QuizCandidate> = {}): QuizCandidate => ({
  id: name.length,
  candidate: { id: name.length, name, email: `${name.toLowerCase()}@example.com`, phone: null, staff_id: null },
  email_status: 'not_sent',
  email_error: null,
  email_sent_at: null,
  started: false,
  created_at: '2026-10-26T10:00:00Z',
  ...extra,
});

const preview: CandidatePreview = {
  candidates: [
    { row: 2, name: 'Ama Mensah', email: 'ama@example.com', phone: '0241234567', staff_id: null, errors: [], known: false },
    { row: 3, name: 'Kofi', email: 'kofi@example.com', phone: null, staff_id: null, errors: [], known: true },
    { row: 4, name: '', email: 'x@example.com', phone: null, staff_id: null, errors: ['The name is missing.'], known: false },
  ],
  summary: { total: 3, ready: 2, with_problems: 1 },
};

function renderSection(q: Quiz = quiz) {
  render(
    <QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}>
      <QuizCandidates quiz={q} />
    </QueryClientProvider>,
  );
}

beforeEach(() => {
  vi.clearAllMocks();
  listQuizCandidates.mockResolvedValue({
    data: [listed('Abena'), listed('Yaw', { started: true, email_status: 'sent' })],
    meta: { current_page: 1, last_page: 1, per_page: 10, total: 2 },
  });
});

describe('QuizCandidates', () => {
  it('previews an uploaded list and adds only the ready rows', async () => {
    const user = userEvent.setup();
    previewCandidates.mockResolvedValue(preview);
    addCandidates.mockResolvedValue({ added: 2, message: '2 candidates were added.' });
    renderSection();

    const file = new File(['x'], 'shortlist.xlsx');
    await user.upload(screen.getByLabelText('Excel file with candidates'), file);

    expect(await screen.findByText('shortlist.xlsx')).toBeInTheDocument();
    expect(screen.getByText(/3 read: 2 ready, 1 with problems/)).toBeInTheDocument();
    expect(screen.getByText('The name is missing.')).toBeInTheDocument();
    expect(screen.getByText('Ready (known from an earlier quiz)')).toBeInTheDocument();

    await user.click(screen.getByRole('button', { name: 'Add 2 candidates' }));

    await waitFor(() => expect(addCandidates).toHaveBeenCalled());
    const [quizId, rows, fileName] = addCandidates.mock.calls[0];
    expect(quizId).toBe(5);
    expect(rows.map((row: { row: number }) => row.row)).toEqual([2, 3]);
    expect(fileName).toBe('shortlist.xlsx');
    expect(await screen.findByText('2 candidates were added.')).toBeInTheDocument();
    expect(screen.queryByText('shortlist.xlsx')).not.toBeInTheDocument();
  });

  it('lists candidates with their email status, and only those not started can be removed', async () => {
    renderSection();

    const abena = (await screen.findByText('Abena')).closest('tr') as HTMLElement;
    const yaw = screen.getByText('Yaw').closest('tr') as HTMLElement;
    expect(within(abena).getByText('Not sent')).toBeInTheDocument();
    expect(within(abena).getByRole('button', { name: 'Remove Abena' })).toBeInTheDocument();
    expect(within(yaw).getByText('Started')).toBeInTheDocument();
    expect(within(yaw).queryByRole('button')).not.toBeInTheDocument();
  });

  it('shows why a file could not be read', async () => {
    const user = userEvent.setup();
    previewCandidates.mockRejectedValue({
      message: 'The given data was invalid.',
      errors: { file: ['The first row must have the headings Name and Email (missing: Email).'] },
    });
    renderSection();

    await user.upload(screen.getByLabelText('Excel file with candidates'), new File(['x'], 'list.xlsx'));

    expect(await screen.findByRole('alert')).toHaveTextContent('missing: Email');
  });

  it('offers no changes once the quiz has closed', async () => {
    renderSection({ ...quiz, status: 'closed' });

    expect(await screen.findByText('Abena')).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Upload Excel' })).not.toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Remove Abena' })).not.toBeInTheDocument();
    expect(screen.getByText(/has closed/)).toBeInTheDocument();
  });
});
