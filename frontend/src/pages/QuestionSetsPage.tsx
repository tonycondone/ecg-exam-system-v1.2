import { useState } from 'react';
import type { FormEvent } from 'react';
import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Link, useNavigate, useParams } from 'react-router-dom';
import { downloadQuestionSet, drawQuestionSet, getQuestionSet, listQuestionSets } from '@/api/questions';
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
import type { ApiError, GeneratedSet } from '@/types';

const labelClassName = 'mb-1 block text-sm font-medium text-gray-700';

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
  const [count, setCount] = useState('20');

  const { data: jobRoles = [], isLoading: rolesLoading } = useJobRoles(user?.directorate_id);
  const { data: subjects = [] } = useSubjects(jobRoleId);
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

  const size = Number(count);
  const canDraw = jobRoleId !== null && Number.isInteger(size) && size >= 1 && size <= 200;

  const onSubmit = (event: FormEvent) => {
    event.preventDefault();
    if (!canDraw || jobRoleId === null) return;
    draw.mutate({ job_role_id: jobRoleId, subject_id: subjectId, count: size });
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
        Pick a job role and how many questions you need. The set is drawn at random from approved
        questions only, and keeps the wording it had when drawn even if a question is edited later.
      </p>

      <form
        onSubmit={onSubmit}
        className="mb-8 grid gap-4 rounded-lg border border-gray-200 bg-white p-5 sm:grid-cols-[2fr_2fr_1fr_auto] sm:items-end"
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
        <div>
          <label htmlFor="set-count" className={labelClassName}>
            Questions
          </label>
          <input
            id="set-count"
            type="number"
            min={1}
            max={200}
            className={`w-full ${inputClassName}`}
            value={count}
            onChange={(event) => setCount(event.target.value)}
          />
        </div>
        <Button type="submit" disabled={!canDraw} isLoading={draw.isPending}>
          Draw set
        </Button>
        {draw.isError && (
          <p className="text-sm text-red-600 sm:col-span-4" role="alert">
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
  const totalMarks = questions.reduce((sum, question) => sum + (question.marks ?? 0), 0);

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
        {questions.length} questions, {totalMarks} marks. Drawn {formatDateTime(set.generated_at)}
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
              <span>
                {question.marks} {question.marks === 1 ? 'mark' : 'marks'}
              </span>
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
              {question.correct_answer || 'Marked by the examiner'}
              {question.explanation && <span className="block">{question.explanation}</span>}
            </p>
          </li>
        ))}
      </ol>
    </div>
  );
}

export default QuestionSetsPage;
