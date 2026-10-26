import { useState } from 'react';
import type { FormEvent, ReactNode } from 'react';
import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Link, useNavigate, useParams } from 'react-router-dom';
import { createQuiz, deleteQuiz, getQuiz, listQuizzes, updateQuiz } from '@/api/quizzes';
import { listQuestionSets } from '@/api/questions';
import { QuizCandidates } from '@/features/quizzes/QuizCandidates';
import { useJobRoles } from '@/features/taxonomy/useTaxonomy';
import { useAuth } from '@/hooks/useAuth';
import { usePagination } from '@/hooks/usePagination';
import { Badge } from '@/components/Badge';
import { Button } from '@/components/Button';
import { PageHeader } from '@/components/PageHeader';
import { Pager } from '@/components/Pager';
import { Spinner } from '@/components/Spinner';
import { Table } from '@/components/Table';
import type { TableColumn } from '@/components/Table';
import { formatDateTime } from '@/utils/formatDate';
import { inputClassName } from '@/utils/ui';
import type { ApiError, Quiz, QuizFormInput, QuizStatus } from '@/types';

const labelClassName = 'mb-1 block text-sm font-medium text-gray-700';

const STATUS: Record<QuizStatus, { label: string; tone: 'blue' | 'green' | 'gray' }> = {
  scheduled: { label: 'Scheduled', tone: 'blue' },
  open: { label: 'Open now', tone: 'green' },
  closed: { label: 'Closed', tone: 'gray' },
};

function StatusBadge({ status }: { status: QuizStatus }) {
  return <Badge tone={STATUS[status].tone}>{STATUS[status].label}</Badge>;
}

/** ISO from the API -> the value a datetime-local input wants, in local time. */
function toLocalInput(iso: string): string {
  const d = new Date(iso);
  const pad = (n: number) => String(n).padStart(2, '0');
  return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T${pad(d.getHours())}:${pad(d.getMinutes())}`;
}

function fromLocalInput(value: string): string {
  return value === '' ? '' : new Date(value).toISOString();
}

/** "1 hour 30 minutes" */
function minutesLabel(total: number): string {
  const hours = Math.floor(total / 60);
  const minutes = total % 60;
  const parts = [];
  if (hours > 0) parts.push(`${hours} ${hours === 1 ? 'hour' : 'hours'}`);
  if (minutes > 0 || hours === 0) parts.push(`${minutes} ${minutes === 1 ? 'minute' : 'minutes'}`);
  return parts.join(' ');
}

/** Exam moderators: their directorate's quizzes. */
export function QuizzesPage() {
  const { listRef, page, setPage, pageSize } = usePagination({ rowHeight: 54 });
  const { data: quizzes, isLoading } = useQuery({
    queryKey: ['quizzes', page, pageSize],
    queryFn: () => listQuizzes({ page, per_page: pageSize }),
    placeholderData: keepPreviousData,
  });

  const columns: TableColumn<Quiz>[] = [
    {
      key: 'title',
      header: 'Quiz',
      render: (row) => (
        <Link className="text-brand-700 hover:underline" to={`/quizzes/${row.id}`}>
          {row.title}
        </Link>
      ),
    },
    { key: 'job_role', header: 'Job role', render: (row) => row.job_role?.name ?? '—' },
    { key: 'opens_at', header: 'Opens', render: (row) => formatDateTime(row.opens_at) },
    { key: 'candidates', header: 'Candidates', render: (row) => row.candidates_count ?? 0 },
    { key: 'status', header: 'Status', render: (row) => <StatusBadge status={row.status} /> },
  ];

  return (
    <div className="mx-auto max-w-4xl">
      <PageHeader
        title="Quizzes"
        actions={
          <Link to="/quizzes/new">
            <Button>New quiz</Button>
          </Link>
        }
      />
      <div ref={listRef}>
        <Table
          columns={columns}
          data={quizzes?.data ?? []}
          rowKey={(row) => row.id}
          isLoading={isLoading}
          emptyMessage="No quizzes yet. Draw a question set for the job role, then create a quiz from it."
        />
        <Pager
          page={page}
          pageSize={pageSize}
          total={quizzes?.meta.total ?? 0}
          onPage={setPage}
          noun="quizzes"
        />
      </div>
    </div>
  );
}

interface FormState {
  title: string;
  instructions: string;
  job_role_id: string;
  generated_set_id: string;
  opens_at: string;
  closes_at: string;
  duration_minutes: string;
  pass_mark_percent: string;
}

function emptyForm(): FormState {
  const opens = new Date();
  opens.setDate(opens.getDate() + 1);
  opens.setHours(9, 0, 0, 0);
  const closes = new Date(opens);
  closes.setHours(11);
  return {
    title: '',
    instructions: '',
    job_role_id: '',
    generated_set_id: '',
    opens_at: toLocalInput(opens.toISOString()),
    closes_at: toLocalInput(closes.toISOString()),
    duration_minutes: '60',
    pass_mark_percent: '80',
  };
}

function formFromQuiz(quiz: Quiz): FormState {
  return {
    title: quiz.title,
    instructions: quiz.instructions ?? '',
    job_role_id: String(quiz.job_role_id),
    generated_set_id: String(quiz.generated_set_id),
    opens_at: toLocalInput(quiz.opens_at),
    closes_at: toLocalInput(quiz.closes_at),
    duration_minutes: String(quiz.duration_minutes),
    pass_mark_percent: String(quiz.pass_mark_percent),
  };
}

/** New quiz, or editing one (/quizzes/:id/edit). */
export function QuizFormPage() {
  const { id } = useParams();
  const { data: quiz, isLoading, error } = useQuery({
    queryKey: ['quizzes', Number(id)],
    queryFn: () => getQuiz(Number(id)),
    enabled: !!id,
  });

  if (id && isLoading) return <Spinner label="Loading the quiz…" />;
  if (id && (error || !quiz)) {
    return (
      <p className="text-sm text-red-600" role="alert">
        {(error as unknown as ApiError)?.message ?? 'This quiz could not be found.'}
      </p>
    );
  }
  return <QuizForm quiz={quiz} />;
}

function Field({ id, label, error, hint, children }: { id: string; label: string; error?: string; hint?: string; children: ReactNode }) {
  return (
    <div>
      <label htmlFor={id} className={labelClassName}>
        {label}
      </label>
      {children}
      {error ? (
        <p className="mt-1 text-xs text-red-700" role="alert">
          {error}
        </p>
      ) : hint ? (
        <p className="mt-1 text-xs text-gray-500">{hint}</p>
      ) : null}
    </div>
  );
}

function QuizForm({ quiz }: { quiz?: Quiz }) {
  const { user } = useAuth();
  const navigate = useNavigate();
  const queryClient = useQueryClient();
  const [form, setForm] = useState<FormState>(() => (quiz ? formFromQuiz(quiz) : emptyForm()));
  const locked = quiz?.started === true;

  const { data: jobRoles = [], isLoading: rolesLoading } = useJobRoles(user?.directorate_id);
  const jobRoleId = form.job_role_id === '' ? null : Number(form.job_role_id);
  const { data: sets, isLoading: setsLoading } = useQuery({
    queryKey: ['question-sets', 'for-job-role', jobRoleId],
    queryFn: () => listQuestionSets({ job_role_id: jobRoleId as number, per_page: 50 }),
    enabled: jobRoleId !== null,
  });

  const save = useMutation({
    mutationFn: (payload: QuizFormInput) => (quiz ? updateQuiz(quiz.id, payload) : createQuiz(payload)),
    onSuccess: (saved) => {
      void queryClient.invalidateQueries({ queryKey: ['quizzes'] });
      navigate(`/quizzes/${saved.id}`);
    },
  });
  const apiError = save.error as unknown as ApiError | null;
  const fieldError = (field: keyof FormState) => apiError?.errors?.[field]?.[0];

  const set = (field: keyof FormState, value: string) => setForm((current) => ({ ...current, [field]: value }));

  const onSubmit = (event: FormEvent) => {
    event.preventDefault();
    save.mutate({
      title: form.title.trim(),
      instructions: form.instructions.trim() === '' ? null : form.instructions.trim(),
      job_role_id: Number(form.job_role_id),
      generated_set_id: Number(form.generated_set_id),
      opens_at: fromLocalInput(form.opens_at),
      closes_at: fromLocalInput(form.closes_at),
      duration_minutes: Number(form.duration_minutes),
      pass_mark_percent: Number(form.pass_mark_percent),
    });
  };

  const lockedHint = locked ? "Candidates have started, so this can't change." : undefined;

  return (
    <div className="mx-auto max-w-3xl">
      <PageHeader title={quiz ? 'Edit quiz' : 'New quiz'} />
      {!quiz && (
        <p className="mb-4 text-sm text-gray-600">
          After you create the quiz, its page opens, where you upload the candidates from Excel.
        </p>
      )}
      <form onSubmit={onSubmit} className="grid gap-4 rounded-lg border border-gray-200 bg-white p-5 sm:grid-cols-2">
        <div className="sm:col-span-2">
          <Field id="quiz-title" label="Name" error={fieldError('title')}>
            <input
              id="quiz-title"
              className={`w-full ${inputClassName}`}
              value={form.title}
              maxLength={255}
              required
              placeholder="e.g. Line technician recruitment, November"
              onChange={(event) => set('title', event.target.value)}
            />
          </Field>
        </div>

        <Field id="quiz-job-role" label="Job role" error={fieldError('job_role_id')} hint={lockedHint}>
          <select
            id="quiz-job-role"
            className={`w-full ${inputClassName}`}
            value={form.job_role_id}
            required
            disabled={rolesLoading || locked}
            onChange={(event) => setForm((current) => ({ ...current, job_role_id: event.target.value, generated_set_id: '' }))}
          >
            <option value="">{jobRoles.length === 0 && !rolesLoading ? 'No job roles in your directorate' : 'Choose a job role'}</option>
            {jobRoles.map((role) => (
              <option key={role.id} value={role.id}>
                {role.name}
              </option>
            ))}
          </select>
        </Field>

        <Field
          id="quiz-set"
          label="Question set"
          error={fieldError('generated_set_id')}
          hint={
            lockedHint ??
            (jobRoleId !== null && !setsLoading && (sets?.data.length ?? 0) === 0
              ? 'No sets drawn for this job role yet. Draw one under Question sets.'
              : undefined)
          }
        >
          <select
            id="quiz-set"
            className={`w-full ${inputClassName}`}
            value={form.generated_set_id}
            required
            disabled={jobRoleId === null || locked}
            onChange={(event) => set('generated_set_id', event.target.value)}
          >
            <option value="">{jobRoleId === null ? 'Choose a job role first' : 'Choose a question set'}</option>
            {(sets?.data ?? []).map((s) => (
              <option key={s.id} value={s.id}>
                {s.question_count} questions, drawn {formatDateTime(s.generated_at)}
              </option>
            ))}
          </select>
        </Field>

        <Field id="quiz-opens" label="Opens" error={fieldError('opens_at')}>
          <input
            id="quiz-opens"
            type="datetime-local"
            className={`w-full ${inputClassName}`}
            value={form.opens_at}
            required
            onChange={(event) => set('opens_at', event.target.value)}
          />
        </Field>
        <Field id="quiz-closes" label="Closes" error={fieldError('closes_at')} hint="Candidates can't start after this.">
          <input
            id="quiz-closes"
            type="datetime-local"
            className={`w-full ${inputClassName}`}
            value={form.closes_at}
            required
            onChange={(event) => set('closes_at', event.target.value)}
          />
        </Field>

        <Field
          id="quiz-duration"
          label="Time allowed (minutes)"
          error={fieldError('duration_minutes')}
          hint={lockedHint ?? 'Counted from when each candidate starts.'}
        >
          <input
            id="quiz-duration"
            type="number"
            min={1}
            max={300}
            className={`w-full ${inputClassName}`}
            value={form.duration_minutes}
            required
            disabled={locked}
            onChange={(event) => set('duration_minutes', event.target.value)}
          />
        </Field>
        <Field id="quiz-pass-mark" label="Pass mark (%)" error={fieldError('pass_mark_percent')} hint={lockedHint}>
          <input
            id="quiz-pass-mark"
            type="number"
            min={1}
            max={100}
            className={`w-full ${inputClassName}`}
            value={form.pass_mark_percent}
            required
            disabled={locked}
            onChange={(event) => set('pass_mark_percent', event.target.value)}
          />
        </Field>

        <div className="sm:col-span-2">
          <Field id="quiz-instructions" label="Instructions for candidates (optional)" error={fieldError('instructions')}>
            <textarea
              id="quiz-instructions"
              rows={3}
              maxLength={2000}
              className={`w-full ${inputClassName}`}
              value={form.instructions}
              onChange={(event) => set('instructions', event.target.value)}
            />
          </Field>
        </div>

        {save.isError && !apiError?.errors && (
          <p className="text-sm text-red-600 sm:col-span-2" role="alert">
            {apiError?.message}
          </p>
        )}

        <div className="flex justify-end gap-2 border-t border-gray-100 pt-4 sm:col-span-2">
          <Link to={quiz ? `/quizzes/${quiz.id}` : '/quizzes'}>
            <Button type="button" variant="secondary">
              Cancel
            </Button>
          </Link>
          <Button type="submit" isLoading={save.isPending}>
            {quiz ? 'Save quiz' : 'Create quiz'}
          </Button>
        </div>
      </form>
    </div>
  );
}

function Detail({ label, children }: { label: string; children: ReactNode }) {
  return (
    <div>
      <dt className="text-xs text-gray-500">{label}</dt>
      <dd className="text-sm text-gray-900">{children}</dd>
    </div>
  );
}

/** One quiz: its details and its candidates. */
export function QuizPage() {
  const { id } = useParams();
  const navigate = useNavigate();
  const queryClient = useQueryClient();
  const { data: quiz, isLoading, error } = useQuery({
    queryKey: ['quizzes', Number(id)],
    queryFn: () => getQuiz(Number(id)),
    enabled: !!id,
    // While code emails are going out, keep the counts and statuses current.
    refetchInterval: (query) => ((query.state.data?.codes_sending ?? 0) > 0 ? 3000 : false),
  });
  const remove = useMutation({
    mutationFn: () => deleteQuiz(Number(id)),
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: ['quizzes'] });
      navigate('/quizzes');
    },
  });

  if (isLoading) return <Spinner label="Loading the quiz…" />;
  if (error || !quiz) {
    return (
      <p className="text-sm text-red-600" role="alert">
        {(error as unknown as ApiError)?.message ?? 'This quiz could not be found.'}
      </p>
    );
  }

  return (
    <div className="mx-auto max-w-4xl">
      <PageHeader
        title={quiz.title}
        actions={
          <div className="flex gap-2">
            <Link to={`/quizzes/${quiz.id}/edit`}>
              <Button variant="secondary">Edit</Button>
            </Link>
            {!quiz.started && (
              <Button
                variant="danger"
                isLoading={remove.isPending}
                onClick={() => {
                  if (window.confirm(`Delete "${quiz.title}"? This can't be undone.`)) remove.mutate();
                }}
              >
                Delete
              </Button>
            )}
          </div>
        }
      />
      {remove.isError && (
        <p className="mb-4 text-sm text-red-700" role="alert">
          {(remove.error as unknown as ApiError).message}
        </p>
      )}

      <section className="mb-6 rounded-lg border border-gray-200 bg-white p-5">
        <div className="mb-4 flex items-center gap-2">
          <StatusBadge status={quiz.status} />
          {quiz.started && <span className="text-xs text-gray-500">Candidates have started</span>}
        </div>
        <dl className="grid gap-4 sm:grid-cols-3">
          <Detail label="Job role">{quiz.job_role?.name ?? '—'}</Detail>
          <Detail label="Question set">
            {quiz.question_set ? (
              <Link className="text-brand-700 hover:underline" to={`/question-sets/${quiz.question_set.id}`}>
                {quiz.question_set.question_count} questions
              </Link>
            ) : (
              '—'
            )}
          </Detail>
          <Detail label="Pass mark">{quiz.pass_mark_percent}%</Detail>
          <Detail label="Opens">{formatDateTime(quiz.opens_at)}</Detail>
          <Detail label="Closes">{formatDateTime(quiz.closes_at)}</Detail>
          <Detail label="Time allowed">{minutesLabel(quiz.duration_minutes)}</Detail>
        </dl>
        {quiz.instructions && (
          <p className="mt-4 border-t border-gray-100 pt-4 text-sm whitespace-pre-line text-gray-700">{quiz.instructions}</p>
        )}
      </section>

      <QuizCandidates quiz={quiz} />
    </div>
  );
}

export default QuizzesPage;
