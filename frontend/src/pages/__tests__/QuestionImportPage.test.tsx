import { beforeEach, describe, expect, it, vi } from 'vitest';
import { render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { MemoryRouter, Outlet, Route, Routes } from 'react-router-dom';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { AuthContext } from '@/context/AuthContext';
import type { AuthContextValue } from '@/context/AuthContext';
import { QuestionImportPage } from '@/pages/QuestionImportPage';
import type { ImportPreview } from '@/api/questions';
import type { User } from '@/types';

const previewQuestionImport = vi.fn();
const importQuestions = vi.fn();
const notify = vi.fn();

vi.mock('@/api/questions', () => ({
  previewQuestionImport: (...args: unknown[]) => previewQuestionImport(...args),
  importQuestions: (...args: unknown[]) => importQuestions(...args),
  downloadImportTemplate: vi.fn(),
}));
vi.mock('@/features/taxonomy/useTaxonomy', () => ({
  useJobRoles: () => ({ data: [{ id: 7, name: 'Lineman', directorate_id: 2 }] }),
  useSubjects: (jobRoleId: number | null) => ({ data: jobRoleId ? [{ id: 3, name: 'Safety', job_role_id: 7 }] : [] }),
}));

const user: User = {
  id: 1,
  name: 'Ama Owusu',
  email: 'ama@ecg.test',
  staff_id: null,
  role: 'admin',
  status: 'active',
  locked_at: null,
  failed_login_attempts: 0,
  must_change_password: false,
  two_factor_enabled: true,
  directorate_id: 2,
  created_at: '2026-01-01T00:00:00Z',
  updated_at: '2026-01-01T00:00:00Z',
};

const preview: ImportPreview = {
  summary: { total: 3, ready: 2, with_problems: 1 },
  questions: [
    {
      number: 1,
      question_text: 'What must you wear when working at height?',
      question_type: 'mcq',
      options: [
        { key: 'A', text: 'A safety harness' },
        { key: 'B', text: 'Nothing' },
      ],
      correct_answer: 'A',
      marks: 1,
      difficulty: 'medium',
      explanation: null,
      errors: [],
    },
    {
      number: 2,
      question_text: 'Copper conducts electricity.',
      question_type: 'true_false',
      options: [],
      correct_answer: 'true',
      marks: 1,
      difficulty: 'medium',
      explanation: null,
      errors: [],
    },
    {
      number: 3,
      question_text: 'Name one item of PPE.',
      question_type: 'essay',
      options: [],
      correct_answer: null,
      marks: 1,
      difficulty: 'medium',
      explanation: null,
      errors: ['No answer found. Add a line like "Answer: True", or the options and "Answer: B".'],
    },
  ],
};

function renderPage() {
  const auth = { user, isAuthenticated: true, isLoading: false } as AuthContextValue;
  render(
    <AuthContext.Provider value={auth}>
      <QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}>
        <MemoryRouter initialEntries={['/questions/import']}>
          <Routes>
            <Route element={<Outlet context={{ notify }} />}>
              <Route path="/questions/import" element={<QuestionImportPage />} />
              <Route path="/questions" element={<p>Questions list</p>} />
            </Route>
          </Routes>
        </MemoryRouter>
      </QueryClientProvider>
    </AuthContext.Provider>,
  );
}

beforeEach(() => {
  vi.clearAllMocks();
});

describe('QuestionImportPage', () => {
  it('reads the document, shows the picked answers, and sends only ready questions for approval', async () => {
    const actor = userEvent.setup();
    previewQuestionImport.mockResolvedValue(preview);
    importQuestions.mockResolvedValue({ created: 2, message: '2 questions were sent for approval.' });
    renderPage();

    const read = screen.getByRole('button', { name: 'Read questions' });
    expect(read).toBeDisabled();

    await actor.selectOptions(screen.getByLabelText('Job role'), '7');
    await actor.selectOptions(screen.getByLabelText('Subject'), '3');
    const file = new File(['docx'], 'safety.docx', {
      type: 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    });
    await actor.upload(screen.getByLabelText('Word document (.docx)'), file);
    await actor.click(read);

    expect(previewQuestionImport).toHaveBeenCalledWith(
      { job_role_id: 7, subject_id: 3, marks: 1, difficulty: 'medium' },
      file,
    );

    // What was read, with the answer it picked.
    expect(await screen.findByText('3 questions read from safety.docx')).toBeInTheDocument();
    expect(screen.getByText(/2 ready, 1 need fixing/)).toBeInTheDocument();
    const first = screen.getByRole('listitem', { name: 'Question 1' });
    expect(within(first).getByText(/A safety harness/)).toHaveClass('text-green-700');
    expect(within(screen.getByRole('listitem', { name: 'Question 2' })).getByText('True')).toBeInTheDocument();
    expect(within(screen.getByRole('listitem', { name: 'Question 3' })).getByText(/No answer found/)).toBeInTheDocument();

    await actor.click(screen.getByRole('button', { name: 'Send 2 for approval' }));

    await waitFor(() => expect(importQuestions).toHaveBeenCalled());
    const [placement, sent] = importQuestions.mock.calls[0];
    expect(placement).toEqual({ job_role_id: 7, subject_id: 3, file_name: 'safety.docx' });
    expect(sent.map((q: { number: number }) => q.number)).toEqual([1, 2]);
    expect(notify).toHaveBeenCalledWith('2 questions were sent for approval.');
    expect(await screen.findByText('Questions list')).toBeInTheDocument();
  });

  it('shows why a document could not be read', async () => {
    const actor = userEvent.setup();
    previewQuestionImport.mockRejectedValue(
      Object.assign(new Error('The given data was invalid.'), {
        errors: { file: ['Upload a Word document saved as .docx.'] },
      }),
    );
    renderPage();

    await actor.selectOptions(screen.getByLabelText('Job role'), '7');
    await actor.selectOptions(screen.getByLabelText('Subject'), '3');
    await actor.upload(screen.getByLabelText('Word document (.docx)'), new File(['x'], 'q.docx'));
    await actor.click(screen.getByRole('button', { name: 'Read questions' }));

    expect(await screen.findByRole('alert')).toHaveTextContent('Upload a Word document saved as .docx.');
  });
});
