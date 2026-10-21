import { useState } from 'react';
import type { FormEvent } from 'react';
import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Link, useNavigate, useParams } from 'react-router-dom';
import {
  downloadQuestionSet,
  drawQuestionSet,
  getAvailableForSet,
  getQuestionSet,
  listQuestionSets,
} from '@/api/questions';
import type { DifficultyCounts } from '@/api/questions';
import { useJobRoles, useSubjects } from '@/features/taxonomy/useTaxonomy';
import { useAuth } from '@/hooks/useAuth';
import { Button } from '@/components/Button';
import { PageHeader } from '@/components/PageHeader';
import { Pager } from '@/components/Pager';
import { Spinner } from '@/components/Spinner';
import { usePagination } from '@/hooks/usePagination';
import { Table } from '@/components/Table';
import type { TableColumn } from '@/components/Table';
import { Badge } from '@/components/Badge';
import { formatDateTime } from '@/utils/formatDate';
import { inputClassName } from '@/utils/ui';
import type { ApiError, DifficultyLevel, GeneratedSet } from '@/types';

const labelClassName = 'mb-1 block text-sm font-medium text-gray-700';

const DIFFICULTIES: DifficultyLevel[] = ['easy', 'medium', 'hard'];
const DIFFICULTY_LABELS: Record<DifficultyLevel, string> = { easy: 'Easy', medium: 'Medium', hard: 'Hard' };
/** The most questions one set can have (matches the server). */
const MAX_SET = 200;

/**
 * Superadmins: draw a random set of approved questions for one job role in
 * their directorate (optionally one subject), and look back at earlier sets.
 */
export function QuestionSetsPage() {
  const { user } = useAuth();
  const navigate = useNavigate();
  const queryClient = useQueryClient();

  const [jobRoleId, setJobRoleId] = useState<number | null>(null);
  const [subjectId, setSubjectId] = useState<number | null>(null);
  const [counts, setCounts] = useState<Record<DifficultyLevel, string>>({ easy: '', medium: '', hard: '' });

  const { data: jobRoles = [], isLoading: rolesLoading } = useJobRoles(user?.directorate_id);
  const { data: subjects = [] } = useSubjects(jobRoleId);
  // How many approved questions each difficulty has, for the chosen job role / subject.
  const { data: available } = useQuery({
    queryKey: ['question-sets', 'available', jobRoleId, subjectId],
    queryFn: () => getAvailableForSet(jobRoleId as number, subjectId),
    enabled: jobRoleId !== null,
  });
  const { listRef, page, setPage, pageSize } = usePagination({ rowHeight: 54 });
  const { data: sets, isLoading: setsLoading } = useQuery({
    queryKey: ['question-sets', page, pageSize],
    queryFn: () => listQuestionSets({ page, per_page: pageSize }),
    placeholderData: keepPreviousData,
  });

  const draw = useMutation({
    mutationFn: drawQuestionSet,
    onSuccess: (set) => {
      void queryClient.invalidateQueries({ queryKey: ['question-sets'] });
      navigate(`/question-sets/${set.id}`);
    },
  });

  const wanted: DifficultyCounts = {
    easy: Math.max(0, Math.floor(Number(counts.easy) || 0)),
    medium: Math.max(0, Math.floor(Number(counts.medium) || 0)),
    hard: Math.max(0, Math.floor(Number(counts.hard) || 0)),
  };
  const total = wanted.easy + wanted.medium + wanted.hard;
  const tooMany = (level: DifficultyLevel) => available !== undefined && wanted[level] > available[level];
  const canDraw = jobRoleId !== null && total >= 1 && total <= MAX_SET && !DIFFICULTIES.some(tooMany);

  const onSubmit = (event: FormEvent) => {
    event.preventDefault();
    if (!canDraw || jobRoleId === null) return;
    draw.mutate({ job_role_id: jobRoleId, subject_id: subjectId, counts: wanted });
  };

  const columns: TableColumn<GeneratedSet>[] = [
    {
      key: 'generated_at',
      header: 'Drawn',
      render: (row) => (
        <Link className="text-brand-700 hover:underline" to={`/question-sets/${row.id}`}>
          {formatDateTime(row.generated_at)}
        </Link>
      ),
    },
    { key: 'job_role', header: 'Job role', render: (row) => row.job_role?.name ?? '—' },
    { key: 'question_count', header: 'Questions', render: (row) => row.question_count },
    { key: 'generator', header: 'Drawn by', render: (row) => row.generator?.name ?? '—' },
  ];

  return (
    <div className="mx-auto max-w-4xl">
      <PageHeader title="Question sets" />
      <p className="mb-6 text-sm text-gray-600">
        Pick a job role and how many easy, medium and hard questions you need. Questions are drawn at
        random from approved questions only, easy first, and keep the wording they had when drawn
        even if a question is edited later.
      </p>

      <form
        onSubmit={onSubmit}
        className="mb-8 grid gap-4 rounded-lg border border-gray-200 bg-white p-5 sm:grid-cols-2"
      >
        <div>
          <label htmlFor="set-job-role" className={labelClassName}>
            Job role
          </label>
          <select
            id="set-job-role"
            className={`w-full ${inputClassName}`}
            value={jobRoleId ?? ''}
            disabled={rolesLoading}
            onChange={(event) => {
              setJobRoleId(event.target.value === '' ? null : Number(event.target.value));
              setSubjectId(null);
            }}
          >
            <option value="">
              {jobRoles.length === 0 && !rolesLoading
                ? 'No job roles in your directorate'
                : 'Choose a job role'}
            </option>
            {jobRoles.map((role) => (
              <option key={role.id} value={role.id}>
                {role.name}
              </option>
            ))}
          </select>
        </div>
        <div>
          <label htmlFor="set-subject" className={labelClassName}>
            Subject
          </label>
          <select
            id="set-subject"
            className={`w-full ${inputClassName}`}
            value={subjectId ?? ''}
            disabled={jobRoleId === null}
            onChange={(event) =>
              setSubjectId(event.target.value === '' ? null : Number(event.target.value))
            }
          >
            <option value="">All subjects</option>
            {subjects.map((subject) => (
              <option key={subject.id} value={subject.id}>
                {subject.name}
              </option>
            ))}
          </select>
        </div>
        <fieldset className="grid gap-4 sm:col-span-2 sm:grid-cols-3">
          <legend className="sr-only">How many questions of each difficulty</legend>
          {DIFFICULTIES.map((level) => (
            <div key={level}>
              <label htmlFor={`set-${level}`} className={labelClassName}>
                {DIFFICULTY_LABELS[level]}
              </label>
              <input
                id={`set-${level}`}
                type="number"
                min={0}
                max={MAX_SET}
                placeholder="0"
                aria-describedby={`set-${level}-available`}
                aria-invalid={tooMany(level)}
                className={`w-full ${inputClassName}${tooMany(level) ? ' border-red-400' : ''}`}
                value={counts[level]}
                onChange={(event) => setCounts({ ...counts, [level]: event.target.value })}
              />
              <p
                id={`set-${level}-available`}
                className={`mt-1 text-xs ${tooMany(level) ? 'text-red-700' : 'text-gray-500'}`}
              >
                {available === undefined
                  ? jobRoleId === null
                    ? 'Choose a job role first'
                    : 'Counting…'
                  : tooMany(level)
                    ? `Only ${available[level]} approved`
                    : `${available[level]} approved`}
              </p>
            </div>
          ))}
        </fieldset>

        <div className="flex flex-wrap items-center justify-between gap-3 border-t border-gray-100 pt-4 sm:col-span-2">
          <p className="text-sm text-gray-700">
            Total: <b>{total}</b> {total === 1 ? 'question' : 'questions'}
            {total > MAX_SET && <span className="text-red-700"> (at most {MAX_SET})</span>}
          </p>
          <Button type="submit" disabled={!canDraw} isLoading={draw.isPending}>
            Draw set
          </Button>
        </div>
        {draw.isError && (
          <p className="text-sm text-red-600 sm:col-span-2" role="alert">
            {(draw.error as unknown as ApiError).message}
          </p>
        )}
      </form>

      <h2 className="mb-3 text-lg font-semibold text-gray-900">Earlier sets</h2>
      <div ref={listRef}>
        <Table
          columns={columns}
          data={sets?.data ?? []}
          rowKey={(row) => row.id}
          isLoading={setsLoading}
          emptyMessage="No sets drawn yet. Choose a job role above to draw the first one."
        />
        <Pager
          page={page}
          pageSize={pageSize}
          total={sets?.meta.total ?? 0}
          onPage={setPage}
          noun="sets"
        />
      </div>
    </div>
  );
}

/** One drawn set with its marking scheme, downloadable as a Word document. */
export function QuestionSetPage() {
  const { id } = useParams();
  const {
    data: set,
    isLoading,
    error,
  } = useQuery({
    queryKey: ['question-sets', Number(id)],
    queryFn: () => getQuestionSet(Number(id)),
    enabled: !!id,
  });
  const download = useMutation({ mutationFn: () => downloadQuestionSet(Number(id)) });

  if (isLoading) return <Spinner label="Loading the set…" />;
  if (error || !set) {
    return (
      <p className="text-sm text-red-600" role="alert">
        {(error as unknown as ApiError)?.message ?? 'This set could not be found.'}
      </p>
    );
  }

  const questions = set.questions ?? [];
  const mix = DIFFICULTIES.map((level) => [level, questions.filter((q) => q.difficulty === level).length] as const)
    .filter(([, n]) => n > 0)
    .map(([level, n]) => `${n} ${level}`)
    .join(', ');

  return (
    <div className="mx-auto max-w-3xl">
      <PageHeader
        title={`${set.job_role?.name ?? 'Question'} set`}
        actions={
          <div className="flex gap-2">
            <Link to="/question-sets">
              <Button variant="secondary">All sets</Button>
            </Link>
            <Button isLoading={download.isPending} onClick={() => download.mutate()}>
              Download Word document
            </Button>
          </div>
        }
      />
      {download.isError && (
        <p className="mb-4 text-sm text-red-700" role="alert">
          {(download.error as unknown as ApiError).message}
        </p>
      )}
      <p className="mb-6 text-sm text-gray-600">
        {questions.length} questions{mix ? ` (${mix})` : ''}. Drawn {formatDateTime(set.generated_at)}
        {set.generator ? ` by ${set.generator.name}` : ''}.
      </p>

      <ol className="flex flex-col gap-4">
        {questions.map((question) => (
          <li
            key={question.question_id}
            className="break-inside-avoid rounded-lg border border-gray-200 bg-white p-4"
          >
            <div className="mb-2 flex flex-wrap items-center gap-2 text-xs text-gray-500">
              <b className="text-sm text-gray-900">{question.position}.</b>
              {question.subject && <span>{question.subject}</span>}
              <Badge tone="blue">{question.difficulty}</Badge>
            </div>
            <p className="whitespace-pre-line text-gray-900">{question.question_text}</p>
            {question.options && question.options.length > 0 && (
              <ul className="mt-2 flex flex-col gap-1 text-sm">
                {question.options.map((option) => (
                  <li
                    key={option.key}
                    className={
                      option.key === question.correct_answer
                        ? 'font-semibold text-green-700'
                        : 'text-gray-700'
                    }
                  >
                    {option.key}. {option.text}
                  </li>
                ))}
              </ul>
            )}
            <p className="mt-3 border-t border-gray-100 pt-2 text-sm text-gray-600">
              <b className="text-gray-800">Answer:</b>{' '}
              {question.question_type === 'true_false' ? (question.correct_answer === 'true' ? 'True' : 'False') : question.correct_answer}
              {question.explanation && <span className="block">{question.explanation}</span>}
            </p>
          </li>
        ))}
      </ol>
    </div>
  );
}

export default QuestionSetsPage;
