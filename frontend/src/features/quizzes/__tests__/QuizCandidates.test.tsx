import { beforeEach, describe, expect, it, vi } from 'vitest';
import { render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { AuthContext } from '@/context/AuthContext';
import type { AuthContextValue } from '@/context/AuthContext';
import { QuizCandidates } from '@/features/quizzes/QuizCandidates';
import type { CandidatePreview, Quiz, QuizCandidate, UserRole } from '@/types';

const listQuizCandidates = vi.fn();
const previewCandidates = vi.fn();
const addCandidates = vi.fn();
const removeCandidate = vi.fn();
const sendCodes = vi.fn();
const resendCode = vi.fn();

vi.mock('@/api/quizzes', () => ({
  listQuizCandidates: (...args: unknown[]) => listQuizCandidates(...args),
  previewCandidates: (...args: unknown[]) => previewCandidates(...args),
  addCandidates: (...args: unknown[]) => addCandidates(...args),
  removeCandidate: (...args: unknown[]) => removeCandidate(...args),
  sendCodes: (...args: unknown[]) => sendCodes(...args),
  resendCode: (...args: unknown[]) => resendCode(...args),
  downloadCandidateTemplate: vi.fn(),
  downloadResults: (...args: unknown[]) => downloadResults(...args),
  giveExtraTime: (...args: unknown[]) => giveExtraTime(...args),
  reopenAttempt: (...args: unknown[]) => reopenAttempt(...args),
  showNewCode: (...args: unknown[]) => showNewCode(...args),
  addNote: (...args: unknown[]) => addNote(...args),
}));

const giveExtraTime = vi.fn();
const reopenAttempt = vi.fn();
const showNewCode = vi.fn();
const addNote = vi.fn();

const downloadResults = vi.fn();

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

/** Signed in as the exam moderator who set the quiz up, unless told otherwise. */
function renderSection(q: Quiz = quiz, role: UserRole = 'moderator') {
  const auth = { user: { id: 1, role }, isAuthenticated: true, isLoading: false } as unknown as AuthContextValue;
  render(
    <AuthContext.Provider value={auth}>
      <QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}>
        <QuizCandidates quiz={q} />
      </QueryClientProvider>
    </AuthContext.Provider>,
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
    // Someone from an earlier quiz is just "Ready", like anyone else.
    expect(screen.getAllByText('Ready')).toHaveLength(2);
    expect(screen.queryByText(/earlier quiz/)).not.toBeInTheDocument();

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
    const user = userEvent.setup();
    renderSection();

    const abena = (await screen.findByText('Abena')).closest('tr') as HTMLElement;
    const yaw = screen.getByText('Yaw').closest('tr') as HTMLElement;
    expect(within(abena).getByText('Not sent')).toBeInTheDocument();
    expect(within(yaw).getByText('In progress')).toBeInTheDocument();

    await user.click(within(abena).getByRole('button', { name: 'Actions for Abena' }));
    expect(screen.getByRole('menuitem', { name: 'Remove' })).toBeInTheDocument();
    await user.keyboard('{Escape}');

    // Yaw is sitting the quiz: that's the invigilator's job, so the
    // moderator has nothing to do on his row.
    expect(within(yaw).queryByRole('button', { name: 'Actions for Yaw' })).not.toBeInTheDocument();
  });

  it('gives the invigilator the lab actions, and none of the set-up ones', async () => {
    const user = userEvent.setup();
    listQuizCandidates.mockResolvedValue({
      data: [listed('Abena', { email_status: 'sent' }), listed('Yaw', { started: true, email_status: 'sent' })],
      meta: { current_page: 1, last_page: 1, per_page: 10, total: 2 },
    });
    renderSection({ ...quiz, codes_to_send: 2 }, 'invigilator');

    const abena = (await screen.findByText('Abena')).closest('tr') as HTMLElement;
    expect(screen.queryByRole('button', { name: 'Upload Excel' })).not.toBeInTheDocument();
    expect(screen.queryByRole('button', { name: /Send codes/ })).not.toBeInTheDocument();

    await user.click(within(abena).getByRole('button', { name: 'Actions for Abena' }));
    expect(screen.getByRole('menuitem', { name: 'Show a new code' })).toBeInTheDocument();
    expect(screen.getByRole('menuitem', { name: 'Resend code email' })).toBeInTheDocument();
    expect(screen.queryByRole('menuitem', { name: 'Remove' })).not.toBeInTheDocument();
    await user.keyboard('{Escape}');

    const yaw = screen.getByText('Yaw').closest('tr') as HTMLElement;
    await user.click(within(yaw).getByRole('button', { name: 'Actions for Yaw' }));
    expect(screen.getByRole('menuitem', { name: 'Give extra time…' })).toBeInTheDocument();
  });

  it('shows why a file could not be read', async () => {
    const user = userEvent.setup();
    previewCandidates.mockRejectedValue({
      message: 'The given data was invalid.',
      errors: { file: ['The first row must have the headings Name and Email (missing: Email).'] },
    });
    renderSection();

    await user.upload(screen.getByLabelText('Excel file with candidates'), new File(['x'], 'list.xlsx'));

    expect(await screen.findByText(/missing: Email/)).toHaveAttribute('role', 'alert');
  });

  it('emails codes to the candidates still waiting for one', async () => {
    const user = userEvent.setup();
    vi.spyOn(window, 'confirm').mockReturnValue(true);
    sendCodes.mockResolvedValue({ queued: 2, message: 'Sending 2 codes.' });
    renderSection({ ...quiz, codes_to_send: 2, codes_sending: 0 });

    await user.click(await screen.findByRole('button', { name: 'Send codes (2)' }));

    expect(window.confirm).toHaveBeenCalledWith('Email an access code to 2 candidates?');
    await waitFor(() => expect(sendCodes).toHaveBeenCalledWith(5));
  });

  it('shows a banner while code emails are going out', async () => {
    renderSection({ ...quiz, codes_to_send: 0, codes_sending: 3 });

    expect(await screen.findByText(/Sending 3 codes/)).toBeInTheDocument();
  });

  it('shows why an email failed and offers to resend it', async () => {
    const user = userEvent.setup();
    vi.spyOn(window, 'confirm').mockReturnValue(true);
    resendCode.mockResolvedValue('Sending a new code to Abena.');
    listQuizCandidates.mockResolvedValue({
      data: [listed('Abena', { email_status: 'failed', email_error: 'Sandbox subdomains are for test purposes only' })],
      meta: { current_page: 1, last_page: 1, per_page: 10, total: 1 },
    });
    renderSection();

    const row = (await screen.findByText('Abena')).closest('tr') as HTMLElement;
    expect(within(row).getByText('Failed')).toBeInTheDocument();
    expect(within(row).getByText('Sandbox subdomains are for test purposes only')).toBeInTheDocument();

    await user.click(within(row).getByRole('button', { name: 'Actions for Abena' }));
    await user.click(screen.getByRole('menuitem', { name: 'Resend code email' }));

    await waitFor(() => expect(resendCode).toHaveBeenCalledWith(5, 5));
  });

  it('offers no Send codes button when everyone has a code', async () => {
    renderSection({ ...quiz, codes_to_send: 0 });

    expect(await screen.findByText('Abena')).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: /Send codes/ })).not.toBeInTheDocument();
  });

  it('shows each result, a summary, and exports the results', async () => {
    const user = userEvent.setup();
    downloadResults.mockResolvedValue(undefined);
    listQuizCandidates.mockResolvedValue({
      data: [
        listed('Abena', {
          started: true,
          submitted: true,
          result: { score: 8, max_score: 10, percent: 80, passed: true, started_at: '', submitted_at: '', submitted_via: 'candidate' },
        }),
        listed('Kofi', {
          started: true,
          submitted: true,
          result: { score: 2, max_score: 3, percent: 66.67, passed: false, started_at: '', submitted_at: '', submitted_via: 'time_up' },
        }),
        listed('Yaw', { started: true }),
      ],
      meta: { current_page: 1, last_page: 1, per_page: 10, total: 3 },
    });
    renderSection({ ...quiz, candidates_count: 4, results: { started: 3, submitted: 2, passed: 1, average_percent: 73.3 } });

    const abena = (await screen.findByText('Abena')).closest('tr') as HTMLElement;
    expect(within(abena).getByText('8/10 · 80%')).toBeInTheDocument();
    expect(within(abena).getByText('Passed')).toBeInTheDocument();
    const kofi = screen.getByText('Kofi').closest('tr') as HTMLElement;
    expect(within(kofi).getByText('2/3 · 66.7%')).toBeInTheDocument();
    expect(within(kofi).getByText('Time ran out')).toBeInTheDocument();
    expect(within(screen.getByText('Yaw').closest('tr') as HTMLElement).getByText('In progress')).toBeInTheDocument();

    const summary = screen.getByLabelText('Results so far');
    expect(within(summary).getByText('73.3%')).toBeInTheDocument();

    await user.click(screen.getByRole('button', { name: 'Export results' }));
    expect(downloadResults).toHaveBeenCalledWith(5);
  });

  it('filters the list by result', async () => {
    const user = userEvent.setup();
    renderSection();

    await screen.findByText('Abena');
    await user.selectOptions(screen.getByLabelText('Show'), 'failed');

    await waitFor(() => expect(listQuizCandidates).toHaveBeenLastCalledWith(5, expect.objectContaining({ result: 'failed' })));
  });

  it('offers no changes once the quiz has closed', async () => {
    renderSection({ ...quiz, status: 'closed' });

    expect(await screen.findByText('Abena')).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Upload Excel' })).not.toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Actions for Abena' })).not.toBeInTheDocument();
    expect(screen.getByText(/has closed/)).toBeInTheDocument();
  });

  it('shows live progress and gives extra time', async () => {
    const user = userEvent.setup();
    giveExtraTime.mockResolvedValue('Yaw has 10 more minutes.');
    const now = Date.now();
    listQuizCandidates.mockResolvedValue({
      data: [
        listed('Yaw', {
          started: true,
          live: {
            answered: 7,
            questions: 15,
            deadline_at: new Date(now + 12 * 60_000).toISOString(),
            last_seen_at: new Date(now - 4 * 60_000).toISOString(),
            extra_minutes: 0,
            reopened: false,
          },
        }),
      ],
      meta: { current_page: 1, last_page: 1, per_page: 10, total: 1 },
    });
    renderSection(quiz, 'invigilator');

    const yaw = (await screen.findByText('Yaw')).closest('tr') as HTMLElement;
    // Just the status and the time left; no answer count or last-seen time.
    expect(within(yaw).getByText('In progress')).toBeInTheDocument();
    expect(within(yaw).getByText('12 min left')).toBeInTheDocument();
    expect(within(yaw).queryByText(/answered/)).not.toBeInTheDocument();
    expect(within(yaw).queryByText(/heard from/i)).not.toBeInTheDocument();

    await user.click(within(yaw).getByRole('button', { name: 'Actions for Yaw' }));
    await user.click(screen.getByRole('menuitem', { name: 'Give extra time…' }));
    await user.click(await screen.findByRole('button', { name: 'Add time' }));

    await waitFor(() => expect(giveExtraTime).toHaveBeenCalledWith(5, 3, 10));
    expect(await screen.findByText('Yaw has 10 more minutes.')).toBeInTheDocument();
  });

  it('reopens a submitted quiz and shows a new code once', async () => {
    const user = userEvent.setup();
    vi.spyOn(window, 'confirm').mockReturnValue(true);
    showNewCode.mockResolvedValue('K7PM-Q2XD');
    listQuizCandidates.mockResolvedValue({
      data: [
        listed('Abena', { blocked: true }),
        listed('Kofi', {
          started: true,
          submitted: true,
          result: { score: 2, max_score: 3, percent: 66.67, passed: false, started_at: '', submitted_at: '', submitted_via: 'time_up' },
        }),
      ],
      meta: { current_page: 1, last_page: 1, per_page: 10, total: 2 },
    });
    renderSection(quiz, 'invigilator');

    const abena = (await screen.findByText('Abena')).closest('tr') as HTMLElement;
    expect(within(abena).getByText(/Blocked after 5 wrong codes/)).toBeInTheDocument();
    await user.click(within(abena).getByRole('button', { name: 'Actions for Abena' }));
    await user.click(screen.getByRole('menuitem', { name: 'Show a new code' }));
    expect(await screen.findByLabelText('Code K7PM-Q2XD')).toBeInTheDocument();
    await user.click(screen.getByRole('button', { name: 'Done' }));

    reopenAttempt.mockResolvedValue('Kofi can carry on for 15 minutes.');
    const kofi = screen.getByText('Kofi').closest('tr') as HTMLElement;
    await user.click(within(kofi).getByRole('button', { name: 'Actions for Kofi' }));
    await user.click(screen.getByRole('menuitem', { name: 'Reopen…' }));
    await user.click(await screen.findByRole('button', { name: 'Reopen' }));

    await waitFor(() => expect(reopenAttempt).toHaveBeenCalledWith(5, 4, 15));
  });

  it('lets the invigilator write a note, shown in the Note column', async () => {
    const user = userEvent.setup();
    addNote.mockResolvedValue({ id: 1, body: 'PC froze, moved to PC 12.', author: 'Ivy', created_at: '' });
    listQuizCandidates.mockResolvedValue({
      data: [
        listed('Yaw', {
          started: true,
          notes: [{ id: 9, body: 'Late start, bus delayed.', author: 'Ivy', created_at: '2026-11-10T08:05:00Z' }],
        }),
      ],
      meta: { current_page: 1, last_page: 1, per_page: 10, total: 1 },
    });
    renderSection(quiz, 'invigilator');

    const yaw = (await screen.findByText('Yaw')).closest('tr') as HTMLElement;
    expect(within(yaw).getByText('Late start, bus delayed.')).toBeInTheDocument();
    expect(screen.getByRole('columnheader', { name: 'Status' })).toBeInTheDocument();
    expect(screen.queryByRole('columnheader', { name: 'Code email' })).not.toBeInTheDocument();

    await user.click(within(yaw).getByRole('button', { name: 'Actions for Yaw' }));
    await user.click(screen.getByRole('menuitem', { name: 'Add note…' }));
    await user.type(await screen.findByLabelText('Note'), 'PC froze, moved to PC 12.');
    await user.click(screen.getByRole('button', { name: 'Save note' }));

    await waitFor(() => expect(addNote).toHaveBeenCalledWith(5, 3, 'PC froze, moved to PC 12.'));
    expect(await screen.findByText('Note saved for Yaw.')).toBeInTheDocument();
  });

  it('lists everyone in the lab, sitting first, so someone without a code is still there', async () => {
    renderSection({ ...quiz, status: 'open' } as Quiz, 'invigilator');

    await waitFor(() =>
      expect(listQuizCandidates).toHaveBeenCalledWith(5, expect.objectContaining({ result: undefined, sort: 'time_left' })),
    );
    expect(await screen.findByText('Sitting first, least time left first')).toBeInTheDocument();
    expect(screen.getByText('Abena')).toBeInTheDocument(); // not started
  });
});
