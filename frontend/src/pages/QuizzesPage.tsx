import { useState } from 'react';
import type { FormEvent, ReactNode } from 'react';
import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Link, useNavigate, useParams } from 'react-router-dom';
import { createQuiz, deleteQuiz, extendQuiz, getQuiz, giveExtraTimeToAll, listQuizzes, updateQuiz } from '@/api/quizzes';
import { getAvailableForSet, listQuestionSets } from '@/api/questions';
import { QuizCandidates } from '@/features/quizzes/QuizCandidates';
import { MinutesDialog } from '@/features/quizzes/TestDayDialogs';
import { useJobRoles, useSubjects } from '@/features/taxonomy/useTaxonomy';
import { useAuth } from '@/hooks/useAuth';
import { usePermissions } from '@/hooks/usePermissions';
import { usePagination } from '@/hooks/usePagination';
import { Badge } from '@/components/Badge';
import { Button } from '@/components/Button';
import { PageHeader } from '@/components/PageHeader';
import { Pager } from '@/components/Pager';
import { Spinner } from '@/components/Spinner';
import { Table } from '@/components/Table';
import type { TableColumn } from '@/components/Table';
import { formatDateTime } from '@/utils/formatDate';
import { expectedShared } from '@/utils/quizPaper';
import { inputClassName } from '@/utils/ui';
import { oneLineClassName } from '@/utils/questionColumns';
import type { ApiError, QuestionMode, Quiz, QuizFormInput, QuizStatus } from '@/types';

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

/** Exam moderators: their directorate's quizzes. Invigilators: every directorate's. */
export function QuizzesPage() {
  const permissions = usePermissions();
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
      className: 'min-w-40',
      render: (row) => (
        <Link className="text-brand-700 hover:underline" to={`/quizzes/${row.id}`}>
          {row.title}
        </Link>
      ),
    },
    ...(permissions.isInvigilator()
      ? [{ key: 'directorate', header: 'Directorate', className: 'min-w-44', render: (row: Quiz) => row.directorate?.name ?? '—' }]
      : []),
    { key: 'job_role', header: 'Job role', className: oneLineClassName, render: (row) => row.job_role?.name ?? '—' },
    { key: 'opens_at', header: 'Opens', className: oneLineClassName, render: (row) => formatDateTime(row.opens_at) },
    { key: 'candidates', header: 'Candidates', render: (row) => row.candidates_count ?? 0 },
    { key: 'status', header: 'Status', className: oneLineClassName, render: (row) => <StatusBadge status={row.status} /> },
  ];

  return (
    <div className="mx-auto max-w-6xl">
      <PageHeader
        title="Quizzes"
        actions={
          permissions.canSetUpQuizzes() ? (
            <Link to="/quizzes/new">
              <Button>New quiz</Button>
            </Link>
          ) : undefined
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
  question_mode: QuestionMode;
  generated_set_id: string;
  subject_id: string;
  easy: string;
  medium: string;
  hard: string;
  opens_at: string;
  closes_at: string;
  duration_minutes: string;
  pass_mark_percent: string;
  requires_safe_exam_browser: boolean;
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
    question_mode: 'set',
    generated_set_id: '',
    subject_id: '',
    easy: '',
    medium: '',
    hard: '',
    opens_at: toLocalInput(opens.toISOString()),
    closes_at: toLocalInput(closes.toISOString()),
    duration_minutes: '60',
    pass_mark_percent: '80',
    requires_safe_exam_browser: false,
  };
}

function formFromQuiz(quiz: Quiz): FormState {
  return {
    title: quiz.title,
    instructions: quiz.instructions ?? '',
    job_role_id: String(quiz.job_role_id),
    question_mode: quiz.question_mode,
    generated_set_id: quiz.generated_set_id === null ? '' : String(quiz.generated_set_id),
    subject_id: quiz.subject_id === null ? '' : String(quiz.subject_id),
    easy: String(quiz.draw_counts?.easy ?? ''),
    medium: String(quiz.draw_counts?.medium ?? ''),
    hard: String(quiz.draw_counts?.hard ?? ''),
    opens_at: toLocalInput(quiz.opens_at),
    closes_at: toLocalInput(quiz.closes_at),
    duration_minutes: String(quiz.duration_minutes),
    pass_mark_percent: String(quiz.pass_mark_percent),
    requires_safe_exam_browser: quiz.requires_safe_exam_browser ?? false,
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

const LEVELS = ['easy', 'medium', 'hard'] as const;
type Level = (typeof LEVELS)[number];
const LEVEL_LABELS: Record<Level, string> = { easy: 'Easy', medium: 'Medium', hard: 'Hard' };

/** "A different paper for each candidate": how many of each difficulty, optionally from one subject. */
function RandomPaperFields({
  jobRoleId,
  subjectId,
  counts,
  onSubject,
  onCount,
  errors,
}: {
  jobRoleId: number | null;
  subjectId: string;
  counts: Record<Level, string>;
  onSubject: (value: string) => void;
  onCount: (level: Level, value: string) => void;
  errors: Record<string, string[]>;
}) {
  const { data: subjects = [] } = useSubjects(jobRoleId);
  const { data: available } = useQuery({
    queryKey: ['question-sets', 'available', jobRoleId, subjectId],
    queryFn: () => getAvailableForSet(jobRoleId as number, subjectId === '' ? null : Number(subjectId)),
    enabled: jobRoleId !== null,
  });

  const wanted = Object.fromEntries(
    LEVELS.map((level) => [level, Math.max(0, Math.floor(Number(counts[level]) || 0))]),
  ) as Record<Level, number>;
  const total = wanted.easy + wanted.medium + wanted.hard;
  const tooMany = (level: Level) => available !== undefined && wanted[level] > available[level];
  const allOf = LEVELS.filter((level) => available !== undefined && wanted[level] > 0 && wanted[level] === available[level]);
  const shared = available && total > 0 && !LEVELS.some(tooMany) ? Math.round(expectedShared(wanted, available)) : null;

  return (
    <div className="grid gap-4 sm:grid-cols-3">
      <div className="sm:col-span-3">
        <Field id="quiz-subject" label="Subject" error={errors.subject_id?.[0]} hint="Leave as All subjects to draw from the whole job role.">
          <select
            id="quiz-subject"
            className={`w-full ${inputClassName}`}
            value={subjectId}
            disabled={jobRoleId === null}
            onChange={(event) => onSubject(event.target.value)}
          >
            <option value="">All subjects</option>
            {subjects.map((subject) => (
              <option key={subject.id} value={subject.id}>
                {subject.name}
              </option>
            ))}
          </select>
        </Field>
      </div>
      {LEVELS.map((level) => (
        <div key={level}>
          <label htmlFor={`quiz-${level}`} className={labelClassName}>
            {LEVEL_LABELS[level]}
          </label>
          <input
            id={`quiz-${level}`}
            type="number"
            min={0}
            max={200}
            placeholder="0"
            aria-describedby={`quiz-${level}-available`}
            aria-invalid={tooMany(level)}
            className={`w-full ${inputClassName}${tooMany(level) ? ' border-red-400' : ''}`}
            value={counts[level]}
            onChange={(event) => onCount(level, event.target.value)}
          />
          <p
            id={`quiz-${level}-available`}
            className={`mt-1 text-xs ${tooMany(level) || errors[`draw_counts.${level}`] ? 'text-red-700' : 'text-gray-500'}`}
          >
            {errors[`draw_counts.${level}`]?.[0] ??
              (available === undefined
                ? jobRoleId === null
                  ? 'Choose a job role first'
                  : 'Counting…'
                : tooMany(level)
                  ? `Only ${available[level]} approved`
                  : `of ${available[level]} approved`)}
          </p>
        </div>
      ))}
      <div className="text-sm text-gray-700 sm:col-span-3" aria-live="polite">
        <p>
          Each candidate gets <b>{total}</b> {total === 1 ? 'question' : 'questions'}, in a shuffled order.
        </p>
        {shared !== null && (
          <p className="text-gray-600">
            Two candidates will share about {shared} of {total}, each in a different place on the paper.
          </p>
        )}
        {allOf.map((level) => (
          <p key={level} className="text-amber-700">
            Every paper will have all {available?.[level]} {level} questions: add more {level} questions to the bank, or ask for fewer.
          </p>
        ))}
        {errors.draw_counts?.[0] && (
          <p className="text-red-700" role="alert">
            {errors.draw_counts[0]}
          </p>
        )}
      </div>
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
    const random = form.question_mode === 'random';
    const count = (value: string) => Math.max(0, Math.floor(Number(value) || 0));
    save.mutate({
      title: form.title.trim(),
      instructions: form.instructions.trim() === '' ? null : form.instructions.trim(),
      job_role_id: Number(form.job_role_id),
      question_mode: form.question_mode,
      generated_set_id: random || form.generated_set_id === '' ? null : Number(form.generated_set_id),
      draw_counts: random ? { easy: count(form.easy), medium: count(form.medium), hard: count(form.hard) } : null,
      subject_id: random && form.subject_id !== '' ? Number(form.subject_id) : null,
      opens_at: fromLocalInput(form.opens_at),
      closes_at: fromLocalInput(form.closes_at),
      duration_minutes: Number(form.duration_minutes),
      pass_mark_percent: Number(form.pass_mark_percent),
      requires_safe_exam_browser: form.requires_safe_exam_browser,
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
            onChange={(event) =>
              setForm((current) => ({ ...current, job_role_id: event.target.value, generated_set_id: '', subject_id: '' }))
            }
          >
            <option value="">{jobRoles.length === 0 && !rolesLoading ? 'No job roles in your directorate' : 'Choose a job role'}</option>
            {jobRoles.map((role) => (
              <option key={role.id} value={role.id}>
                {role.name}
              </option>
            ))}
          </select>
        </Field>

        <div className="hidden sm:block" aria-hidden="true" />

        <fieldset className="sm:col-span-2" disabled={locked}>
          <legend className={labelClassName}>Questions</legend>
          <div className="mb-3 flex flex-col gap-2 sm:flex-row sm:gap-6">
            {(
              [
                ['set', 'Same paper for everyone', 'A question set you drew'],
                ['random', 'A different paper for each candidate', 'Drawn from the bank when each candidate starts'],
              ] as const
            ).map(([mode, label, detail]) => (
              <label key={mode} className="flex cursor-pointer items-start gap-2 text-sm">
                <input
                  type="radio"
                  name="question_mode"
                  className="mt-1"
                  value={mode}
                  checked={form.question_mode === mode}
                  onChange={() => set('question_mode', mode)}
                />
                <span>
                  <span className="block font-medium text-gray-900">{label}</span>
                  <span className="text-xs text-gray-500">{detail}</span>
                </span>
              </label>
            ))}
          </div>
          {lockedHint && <p className="mb-2 text-xs text-gray-500">{lockedHint}</p>}
          {fieldError('question_mode') && (
            <p className="mb-2 text-xs text-red-700" role="alert">
              {fieldError('question_mode')}
            </p>
          )}

          {form.question_mode === 'set' ? (
            <Field
              id="quiz-set"
              label="Question set"
              error={fieldError('generated_set_id')}
              hint={
                jobRoleId !== null && !setsLoading && (sets?.data.length ?? 0) === 0
                  ? 'No sets drawn for this job role yet. Draw one under Question sets, or choose a different paper for each candidate.'
                  : undefined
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
          ) : (
            <RandomPaperFields
              jobRoleId={jobRoleId}
              subjectId={form.subject_id}
              counts={{ easy: form.easy, medium: form.medium, hard: form.hard }}
              onSubject={(value) => set('subject_id', value)}
              onCount={(level, value) => set(level, value)}
              errors={apiError?.errors ?? {}}
            />
          )}
        </fieldset>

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
          <label htmlFor="quiz-seb" className="flex cursor-pointer items-start gap-3 rounded-lg border border-gray-200 bg-gray-50 p-4">
            <input
              id="quiz-seb"
              type="checkbox"
              className="mt-1"
              checked={form.requires_safe_exam_browser}
              disabled={locked}
              onChange={(event) =>
                setForm((current) => ({ ...current, requires_safe_exam_browser: event.target.checked }))
              }
            />
            <span>
              <span className="block text-sm font-medium text-gray-900">Require Safe Exam Browser</span>
              <span className="block text-xs text-gray-500">
                Store this requirement for the exam lab. Browser checks are not enforced yet.
              </span>
            </span>
          </label>
          {fieldError('requires_safe_exam_browser') && (
            <p className="mt-2 text-xs text-red-700" role="alert">
              {fieldError('requires_safe_exam_browser')}
            </p>
          )}
        </div>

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
  const permissions = usePermissions();
  const queryClient = useQueryClient();
  const { data: quiz, isLoading, error } = useQuery({
    queryKey: ['quizzes', Number(id)],
    queryFn: () => getQuiz(Number(id)),
    enabled: !!id,
    // Keep the counts current: quickly while code emails go out, every half
    // minute while candidates are sitting the quiz.
    refetchInterval: (query) => {
      const data = query.state.data;
      if ((data?.codes_sending ?? 0) > 0) return 3000;
      const sitting = (data?.results?.started ?? 0) > (data?.results?.submitted ?? 0);
      return data?.status === 'open' || sitting ? 15_000 : false;
    },
  });
  const [extending, setExtending] = useState(false);
  const [notice, setNotice] = useState<string | null>(null);
  const extend = useMutation({
    mutationFn: (minutes: number) => extendQuiz(Number(id), minutes),
    onSuccess: (message) => {
      setExtending(false);
      setNotice(message);
      void queryClient.invalidateQueries({ queryKey: ['quizzes'] });
    },
  });
  const [givingTime, setGivingTime] = useState(false);
  const extraTimeForAll = useMutation({
    mutationFn: (minutes: number) => giveExtraTimeToAll(Number(id), minutes),
    onSuccess: (message) => {
      setGivingTime(false);
      setNotice(message);
      void queryClient.invalidateQueries({ queryKey: ['quizzes'] });
    },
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

  const sitting = Math.max(0, (quiz.results?.started ?? 0) - (quiz.results?.submitted ?? 0));

  return (
    <div className="mx-auto max-w-4xl">
      <PageHeader
        title={quiz.title}
        actions={
          <div className="flex gap-2">
            {permissions.canInvigilate() && sitting > 0 && (
              <Button variant="secondary" onClick={() => setGivingTime(true)}>
                Extra time for everyone
              </Button>
            )}
            {permissions.canInvigilate() && quiz.started && (
              <Button variant="secondary" onClick={() => setExtending(true)}>
                Extend closing time
              </Button>
            )}
            {permissions.canSetUpQuizzes() && (
              <Link to={`/quizzes/${quiz.id}/edit`}>
                <Button variant="secondary">Edit</Button>
              </Link>
            )}
            {permissions.canSetUpQuizzes() && !quiz.started && (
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
      {notice && (
        <p className="mb-4 rounded-md bg-green-50 px-3 py-2 text-sm text-green-800" role="status">
          {notice}
        </p>
      )}
      {extending && (
        <MinutesDialog
          title="Extend closing time"
          description={`The quiz now closes at ${formatDateTime(quiz.closes_at)}. Candidates can start until the new time; anyone already sitting it keeps their own time allowed.`}
          confirmLabel="Extend"
          initialMinutes={15}
          isPending={extend.isPending}
          error={extend.isError ? (extend.error as unknown as ApiError).message : null}
          onConfirm={(minutes) => extend.mutate(minutes)}
          onClose={() => {
            setExtending(false);
            extend.reset();
          }}
        />
      )}
      {givingTime && (
        <MinutesDialog
          title="Extra time for everyone"
          description={`Adds time for the ${sitting === 1 ? 'candidate' : `${sitting} candidates`} sitting the quiz now; anyone whose time just ran out continues from now. Candidates who haven't started still get the full ${quiz.duration_minutes} minutes when they do.`}
          confirmLabel="Give extra time"
          initialMinutes={10}
          isPending={extraTimeForAll.isPending}
          error={extraTimeForAll.isError ? (extraTimeForAll.error as unknown as ApiError).message : null}
          onConfirm={(minutes) => extraTimeForAll.mutate(minutes)}
          onClose={() => {
            setGivingTime(false);
            extraTimeForAll.reset();
          }}
        />
      )}

      <section className="mb-6 rounded-lg border border-gray-200 bg-white p-5">
        <div className="mb-4 flex items-center gap-2">
          <StatusBadge status={quiz.status} />
        </div>
        <dl className="grid gap-4 sm:grid-cols-3">
          <Detail label="Job role">{quiz.job_role?.name ?? '—'}</Detail>
          {quiz.question_mode === 'random' ? (
            <Detail label="Questions">
              {quiz.question_count}, a different paper for each candidate
              <span className="block text-xs text-gray-500">
                {(['easy', 'medium', 'hard'] as const)
                  .filter((level) => (quiz.draw_counts?.[level] ?? 0) > 0)
                  .map((level) => `${quiz.draw_counts?.[level]} ${level}`)
                  .join(', ')}
                {quiz.subject ? ` from ${quiz.subject.name}` : ''}
              </span>
            </Detail>
          ) : (
            <Detail label="Question set">
              {quiz.question_set ? (
                <Link className="text-brand-700 hover:underline" to={`/question-sets/${quiz.question_set.id}`}>
                  {quiz.question_set.question_count} questions
                </Link>
              ) : (
                '—'
              )}
            </Detail>
          )}
          <Detail label="Pass mark">{quiz.pass_mark_percent}%</Detail>
          <Detail label="Safe Exam Browser">
            {quiz.requires_safe_exam_browser ? 'Required' : 'Not required'}
          </Detail>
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
