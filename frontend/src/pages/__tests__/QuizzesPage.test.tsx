import { beforeEach, describe, expect, it, vi } from 'vitest';
import { render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { MemoryRouter, Route, Routes } from 'react-router-dom';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { AuthContext } from '@/context/AuthContext';
import type { AuthContextValue } from '@/context/AuthContext';
import { QuizFormPage, QuizPage } from '@/pages/QuizzesPage';
import type { Quiz, User } from '@/types';

const createQuiz = vi.fn();
const updateQuiz = vi.fn();
const getQuiz = vi.fn();
const listQuestionSets = vi.fn();

vi.mock('@/api/quizzes', () => ({
  createQuiz: (...args: unknown[]) => createQuiz(...args),
  updateQuiz: (...args: unknown[]) => updateQuiz(...args),
  getQuiz: (...args: unknown[]) => getQuiz(...args),
  listQuizzes: vi.fn(),
  deleteQuiz: vi.fn(),
  listQuizCandidates: () => Promise.resolve({ data: [], meta: { current_page: 1, last_page: 1, per_page: 10, total: 0 } }),
  downloadCandidateTemplate: vi.fn(),
  previewCandidates: vi.fn(),
  addCandidates: vi.fn(),
  removeCandidate: vi.fn(),
}));
vi.mock('@/api/questions', () => ({
  listQuestionSets: (...args: unknown[]) => listQuestionSets(...args),
  getAvailableForSet: () => Promise.resolve({ easy: 50, medium: 50, hard: 50 }),
}));
vi.mock('@/features/taxonomy/useTaxonomy', () => ({
  useJobRoles: () => ({ data: [{ id: 7, name: 'Lineman', directorate_id: 2 }], isLoading: false }),
  useSubjects: () => ({ data: [{ id: 3, name: 'Safety' }] }),
}));

const moderator = {
  id: 1,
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

const quiz: Quiz = {
  id: 5,
  title: 'Lineman recruitment',
  instructions: null,
  directorate_id: 2,
  job_role_id: 7,
  job_role: { id: 7, name: 'Lineman' },
  question_mode: 'set',
  generated_set_id: 12,
  draw_counts: null,
  subject_id: null,
  question_count: 50,
  question_set: { id: 12, question_count: 50, generated_at: '2026-10-20T10:00:00Z' },
  opens_at: '2026-11-02T09:00:00Z',
  closes_at: '2026-11-02T11:00:00Z',
  duration_minutes: 60,
  pass_mark_percent: 80,
  status: 'scheduled',
  candidates_count: 0,
  started: false,
  creator: { id: 1, name: 'Ama Owusu' },
  created_at: '2026-10-20T10:00:00Z',
  updated_at: '2026-10-20T10:00:00Z',
};

function renderAt(path: string) {
  render(
    <AuthContext.Provider value={{ user: moderator, isAuthenticated: true, isLoading: false } as AuthContextValue}>
      <QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}>
        <MemoryRouter initialEntries={[path]}>
          <Routes>
            <Route path="/quizzes/new" element={<QuizFormPage />} />
            <Route path="/quizzes/:id/edit" element={<QuizFormPage />} />
            <Route path="/quizzes/:id" element={<QuizPage />} />
          </Routes>
        </MemoryRouter>
      </QueryClientProvider>
    </AuthContext.Provider>,
  );
}

beforeEach(() => {
  vi.clearAllMocks();
  listQuestionSets.mockResolvedValue({
    data: [{ id: 12, job_role_id: 7, question_count: 50, generated_at: '2026-10-20T10:00:00Z' }],
    meta: { current_page: 1, last_page: 1, per_page: 50, total: 1 },
  });
  getQuiz.mockResolvedValue(quiz);
});

describe('QuizFormPage', () => {
  it("creates a quiz from the job role's question set, pass mark 80 by default", async () => {
    const user = userEvent.setup();
    createQuiz.mockResolvedValue(quiz);
    renderAt('/quizzes/new');

    await user.type(screen.getByLabelText('Name'), 'Lineman recruitment');
    await user.selectOptions(screen.getByLabelText('Job role'), '7');
    await waitFor(() => expect(listQuestionSets).toHaveBeenCalledWith({ job_role_id: 7, per_page: 50 }));
    await user.selectOptions(await screen.findByLabelText('Question set'), '12');
    expect(screen.getByLabelText('Pass mark (%)')).toHaveValue(80);

    await user.click(screen.getByRole('button', { name: 'Create quiz' }));

    await waitFor(() => expect(createQuiz).toHaveBeenCalled());
    const payload = createQuiz.mock.calls[0][0];
    expect(payload).toMatchObject({
      title: 'Lineman recruitment',
      instructions: null,
      job_role_id: 7,
      generated_set_id: 12,
      duration_minutes: 60,
      pass_mark_percent: 80,
    });
    expect(new Date(payload.closes_at).getTime()).toBeGreaterThan(new Date(payload.opens_at).getTime());
    expect(await screen.findByRole('heading', { name: 'Lineman recruitment' })).toBeInTheDocument();
  });

  it('creates a quiz with a different paper for each candidate', async () => {
    const user = userEvent.setup();
    createQuiz.mockResolvedValue(quiz);
    renderAt('/quizzes/new');

    await user.type(screen.getByLabelText('Name'), 'Lineman recruitment');
    await user.selectOptions(screen.getByLabelText('Job role'), '7');
    await user.click(screen.getByLabelText(/A different paper for each candidate/));
    expect(screen.queryByLabelText('Question set')).not.toBeInTheDocument();

    await user.type(screen.getByLabelText('Easy'), '17');
    await user.type(screen.getByLabelText('Medium'), '17');
    await user.type(screen.getByLabelText('Hard'), '16');
    expect(await screen.findAllByText('of 50 approved')).toHaveLength(3);
    expect(screen.getByText(/Each candidate gets/)).toHaveTextContent('Each candidate gets 50 questions');
    // 17*17/50 + 17*17/50 + 16*16/50 = 16.7
    expect(screen.getByText(/Two candidates will share about 17 of 50/)).toBeInTheDocument();

    await user.click(screen.getByRole('button', { name: 'Create quiz' }));

    await waitFor(() => expect(createQuiz).toHaveBeenCalled());
    expect(createQuiz.mock.calls[0][0]).toMatchObject({
      question_mode: 'random',
      generated_set_id: null,
      draw_counts: { easy: 17, medium: 17, hard: 16 },
      subject_id: null,
    });
  });

  it('warns when every paper would get all the questions of a difficulty', async () => {
    const user = userEvent.setup();
    renderAt('/quizzes/new');

    await user.selectOptions(screen.getByLabelText('Job role'), '7');
    await user.click(screen.getByLabelText(/A different paper for each candidate/));
    await user.type(screen.getByLabelText('Hard'), '50');

    expect(await screen.findByText(/Every paper will have all 50 hard questions/)).toBeInTheDocument();
  });

  it('shows the server message under the field it is about', async () => {
    const user = userEvent.setup();
    createQuiz.mockRejectedValue({
      message: 'The given data was invalid.',
      errors: { duration_minutes: ["The quiz is only open for 120 minutes, so the time allowed can't be longer."] },
    });
    renderAt('/quizzes/new');

    await user.type(screen.getByLabelText('Name'), 'Lineman recruitment');
    await user.selectOptions(screen.getByLabelText('Job role'), '7');
    await user.selectOptions(await screen.findByLabelText('Question set'), '12');
    await user.click(screen.getByRole('button', { name: 'Create quiz' }));

    expect(await screen.findByText(/only open for 120 minutes/)).toBeInTheDocument();
  });

  it('locks the paper, timing and pass mark once candidates have started', async () => {
    getQuiz.mockResolvedValue({ ...quiz, started: true });
    renderAt('/quizzes/5/edit');

    expect(await screen.findByLabelText('Name')).toBeEnabled();
    expect(screen.getByLabelText('Job role')).toBeDisabled();
    expect(screen.getByLabelText('Question set')).toBeDisabled();
    expect(screen.getByLabelText('Time allowed (minutes)')).toBeDisabled();
    expect(screen.getByLabelText('Pass mark (%)')).toBeDisabled();
  });
});

describe('QuizPage', () => {
  it('shows the details and offers Delete only before anyone starts', async () => {
    renderAt('/quizzes/5');

    expect(await screen.findByRole('heading', { name: 'Lineman recruitment' })).toBeInTheDocument();
    expect(screen.getByText('Scheduled')).toBeInTheDocument();
    expect(screen.getByText('50 questions')).toBeInTheDocument();
    expect(screen.getByText('80%')).toBeInTheDocument();
    expect(screen.getByText('1 hour')).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Delete' })).toBeInTheDocument();
  });

  it('hides Delete once candidates have started', async () => {
    getQuiz.mockResolvedValue({ ...quiz, started: true, status: 'open' });
    renderAt('/quizzes/5');

    expect(await screen.findByText('Open now')).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Delete' })).not.toBeInTheDocument();
  });
});
