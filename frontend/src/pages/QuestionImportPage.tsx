import { useState } from 'react';
import type { FormEvent } from 'react';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import { useNavigate, useOutletContext } from 'react-router-dom';
import { downloadImportTemplate, importQuestions, previewQuestionImport } from '@/api/questions';
import type { ImportPreview, ImportedQuestion } from '@/api/questions';
import { useJobRoles, useSubjects } from '@/features/taxonomy/useTaxonomy';
import { useAuth } from '@/hooks/useAuth';
import { Button } from '@/components/Button';
import { PageHeader } from '@/components/PageHeader';
import { Badge } from '@/components/Badge';
import type { LayoutContext } from '@/components/AppLayout';
import { inputClassName } from '@/utils/ui';
import type { ApiError, DifficultyLevel } from '@/types';

const labelClassName = 'mb-1 block text-sm font-medium text-gray-700';

const TYPE_LABELS: Record<ImportedQuestion['question_type'], string> = {
  mcq: 'Multiple choice',
  true_false: 'True or false',
  essay: 'Written answer',
};

const EXAMPLE = `1. What must you wear when working at height?
A. A safety harness
B. Nothing
Answer: A

2. The earth conductor is green and yellow.
Answer: True`;

/**
 * Bulk upload: read a Word document of questions with their answers, show
 * what the system understood, then send every ready question to Pending
 * review in one go. Questions are filed under the job role and subject
 * chosen here, in the author's own directorate.
 */
export function QuestionImportPage() {
  const { user } = useAuth();
  const { notify } = useOutletContext<LayoutContext>();
  const navigate = useNavigate();
  const queryClient = useQueryClient();

  const [jobRoleId, setJobRoleId] = useState<number | null>(null);
  const [subjectId, setSubjectId] = useState<number | null>(null);
  const [marks, setMarks] = useState('1');
  const [difficulty, setDifficulty] = useState<DifficultyLevel>('medium');
  const [file, setFile] = useState<File | null>(null);
  const [preview, setPreview] = useState<ImportPreview | null>(null);
  const [onlyProblems, setOnlyProblems] = useState(false);

  const { data: jobRoles = [] } = useJobRoles(user?.directorate_id);
  const { data: subjects = [] } = useSubjects(jobRoleId);

  const read = useMutation({
    mutationFn: () =>
      previewQuestionImport(
        { job_role_id: jobRoleId as number, subject_id: subjectId as number, marks: Number(marks), difficulty },
        file as File,
      ),
    onSuccess: (result) => {
      setPreview(result);
      setOnlyProblems(false);
    },
  });

  const send = useMutation({
    mutationFn: () =>
      importQuestions(
        { job_role_id: jobRoleId as number, subject_id: subjectId as number, file_name: file?.name ?? '' },
        (preview?.questions ?? []).filter((q) => q.errors.length === 0),
      ),
    onSuccess: ({ message }) => {
      void queryClient.invalidateQueries({ queryKey: ['questions'] });
      void queryClient.invalidateQueries({ queryKey: ['approvals'] });
      notify(message);
      navigate('/questions?status=pending');
    },
  });

  const template = useMutation({ mutationFn: downloadImportTemplate });

  const canRead = jobRoleId !== null && subjectId !== null && file !== null && Number(marks) >= 1;
  const readError = read.error as ApiError | null;

  const onRead = (event: FormEvent) => {
    event.preventDefault();
    if (canRead) read.mutate();
  };

  const startOver = () => {
    setPreview(null);
    setFile(null);
    read.reset();
    send.reset();
  };

  const jobRoleName = jobRoles.find((r) => r.id === jobRoleId)?.name;
  const subjectName = subjects.find((s) => s.id === subjectId)?.name;

  return (
    <div className="mx-auto max-w-4xl">
      <PageHeader
        title="Upload questions"
        actions={
          <Button variant="secondary" isLoading={template.isPending} onClick={() => template.mutate()}>
            Download sample document
          </Button>
        }
      />

      {!preview ? (
        <form onSubmit={onRead} className="flex flex-col gap-6">
          <p className="text-sm text-gray-600">
            Upload a Word document of questions with their answers. You&apos;ll see what was read before anything is
            saved, then every question goes to a superadmin for approval.
          </p>

          <section className="grid gap-4 rounded-lg border border-gray-200 bg-white p-5 sm:grid-cols-2">
            <div>
              <label htmlFor="imp-job-role" className={labelClassName}>
                Job role
              </label>
              <select
                id="imp-job-role"
                className={`w-full ${inputClassName}`}
                value={jobRoleId ?? ''}
                onChange={(event) => {
                  setJobRoleId(event.target.value === '' ? null : Number(event.target.value));
                  setSubjectId(null);
                }}
              >
                <option value="">Choose a job role</option>
                {jobRoles.map((role) => (
                  <option key={role.id} value={role.id}>
                    {role.name}
                  </option>
                ))}
              </select>
            </div>
            <div>
              <label htmlFor="imp-subject" className={labelClassName}>
                Subject
              </label>
              <select
                id="imp-subject"
                className={`w-full ${inputClassName}`}
                value={subjectId ?? ''}
                disabled={jobRoleId === null}
                onChange={(event) => setSubjectId(event.target.value === '' ? null : Number(event.target.value))}
              >
                <option value="">
                  {jobRoleId === null
                    ? 'Choose a job role first'
                    : subjects.length === 0
                      ? 'This job role has no subjects yet'
                      : 'Choose a subject'}
                </option>
                {subjects.map((subject) => (
                  <option key={subject.id} value={subject.id}>
                    {subject.name}
                  </option>
                ))}
              </select>
            </div>
            <div>
              <label htmlFor="imp-marks" className={labelClassName}>
                Marks per question
              </label>
              <input
                id="imp-marks"
                type="number"
                min={1}
                max={100}
                className={`w-full ${inputClassName}`}
                value={marks}
                onChange={(event) => setMarks(event.target.value)}
              />
            </div>
            <div>
              <label htmlFor="imp-difficulty" className={labelClassName}>
                Difficulty
              </label>
              <select
                id="imp-difficulty"
                className={`w-full ${inputClassName}`}
                value={difficulty}
                onChange={(event) => setDifficulty(event.target.value as DifficultyLevel)}
              >
                <option value="easy">Easy</option>
                <option value="medium">Medium</option>
                <option value="hard">Hard</option>
              </select>
            </div>
            <p className="text-xs text-gray-500 sm:col-span-2">
              Marks and difficulty apply to every question unless the document sets them for a question
              (&quot;Marks: 2&quot;, &quot;Difficulty: hard&quot;).
            </p>
            <div className="sm:col-span-2">
              <label htmlFor="imp-file" className={labelClassName}>
                Word document (.docx)
              </label>
              <input
                id="imp-file"
                type="file"
                accept=".docx,application/vnd.openxmlformats-officedocument.wordprocessingml.document"
                className="block w-full text-sm text-gray-700 file:mr-3 file:rounded-md file:border-0 file:bg-brand-50 file:px-3 file:py-2 file:text-sm file:font-medium file:text-brand-700 hover:file:bg-brand-100"
                onChange={(event) => setFile(event.target.files?.[0] ?? null)}
              />
            </div>
            {readError && (
              <p className="text-sm text-red-700 sm:col-span-2" role="alert">
                {readError.errors ? Object.values(readError.errors).flat().join(' ') : readError.message}
              </p>
            )}
            <div className="sm:col-span-2">
              <Button type="submit" disabled={!canRead} isLoading={read.isPending}>
                Read questions
              </Button>
            </div>
          </section>

          <section className="rounded-lg border border-gray-200 bg-gray-50 p-5 text-sm text-gray-700">
            <h2 className="mb-2 font-semibold text-gray-900">How to lay out the document</h2>
            <div className="grid gap-4 sm:grid-cols-[1fr_1.2fr]">
              <pre className="whitespace-pre-wrap rounded-md border border-gray-200 bg-white p-3 font-sans text-[13px] leading-6">
                {EXAMPLE}
              </pre>
              <ul className="list-disc space-y-1 pl-5">
                <li>Number each question. Word&apos;s automatic numbering works too.</li>
                <li>Put the options under it as A., B., C. ...</li>
                <li>
                  Add <b>Answer: B</b> under the options, or put a <b>*</b> after the correct option.
                </li>
                <li>
                  No options and <b>Answer: True</b> or <b>False</b> makes a true-or-false question.
                </li>
                <li>No options and any other answer makes a written question; the answer guides reviewers.</li>
                <li>Up to 200 questions per document.</li>
              </ul>
            </div>
          </section>
        </form>
      ) : (
        <PreviewList
          preview={preview}
          fileName={file?.name ?? ''}
          placement={`${jobRoleName ?? ''} › ${subjectName ?? ''}`}
          onlyProblems={onlyProblems}
          onToggleProblems={setOnlyProblems}
          sending={send.isPending}
          sendError={(send.error as ApiError | null)?.message ?? null}
          onSend={() => send.mutate()}
          onStartOver={startOver}
        />
      )}
    </div>
  );
}

function PreviewList({
  preview,
  fileName,
  placement,
  onlyProblems,
  onToggleProblems,
  sending,
  sendError,
  onSend,
  onStartOver,
}: {
  preview: ImportPreview;
  fileName: string;
  placement: string;
  onlyProblems: boolean;
  onToggleProblems: (value: boolean) => void;
  sending: boolean;
  sendError: string | null;
  onSend: () => void;
  onStartOver: () => void;
}) {
  const { total, ready, with_problems: problems } = preview.summary;
  const shown = onlyProblems ? preview.questions.filter((q) => q.errors.length > 0) : preview.questions;

  return (
    <div className="flex flex-col gap-4">
      <section className="sticky top-0 z-10 flex flex-wrap items-center gap-3 rounded-lg border border-gray-200 bg-white p-4 shadow-sm">
        <div className="min-w-0 flex-1">
          <p className="font-medium text-gray-900">
            {total} {total === 1 ? 'question' : 'questions'} read from {fileName}
          </p>
          <p className="text-sm text-gray-600">
            Going to {placement}.{' '}
            {problems === 0
              ? 'All of them are ready.'
              : `${ready} ready, ${problems} need fixing in the document. Those won't be sent.`}
          </p>
        </div>
        <Button variant="secondary" onClick={onStartOver} disabled={sending}>
          Choose another file
        </Button>
        <Button onClick={onSend} disabled={ready === 0} isLoading={sending}>
          {ready === 0 ? 'Nothing ready to send' : `Send ${ready} for approval`}
        </Button>
        {sendError && (
          <p className="w-full text-sm text-red-700" role="alert">
            {sendError}
          </p>
        )}
      </section>

      {problems > 0 && (
        <label className="flex items-center gap-2 text-sm text-gray-700">
          <input type="checkbox" checked={onlyProblems} onChange={(event) => onToggleProblems(event.target.checked)} />
          Show only the {problems} that need fixing
        </label>
      )}

      <ol className="flex flex-col gap-3">
        {shown.map((question) => (
          <ImportedQuestionCard key={question.number} question={question} />
        ))}
      </ol>
    </div>
  );
}

function ImportedQuestionCard({ question }: { question: ImportedQuestion }) {
  const hasProblems = question.errors.length > 0;

  return (
    <li
      className={`rounded-lg border bg-white p-4 ${hasProblems ? 'border-red-200' : 'border-gray-200'}`}
      aria-label={`Question ${question.number}`}
    >
      <div className="mb-2 flex flex-wrap items-center gap-2 text-xs text-gray-500">
        <b className="text-sm text-gray-900">{question.number}.</b>
        <span>{TYPE_LABELS[question.question_type]}</span>
        <Badge tone="blue">{question.difficulty}</Badge>
        <span>
          {question.marks} {question.marks === 1 ? 'mark' : 'marks'}
        </span>
        {hasProblems ? <Badge tone="red">Needs fixing</Badge> : <Badge tone="green">Ready</Badge>}
      </div>

      <p className="whitespace-pre-line text-gray-900">{question.question_text || '—'}</p>

      {question.question_type === 'mcq' && question.options.length > 0 && (
        <ul className="mt-2 flex flex-col gap-1 text-sm">
          {question.options.map((option) => {
            const correct = option.key === question.correct_answer;
            return (
              <li key={option.key} className={correct ? 'font-semibold text-green-700' : 'text-gray-700'}>
                {option.key}. {option.text}
                {correct && <span className="sr-only"> (correct answer)</span>}
                {correct && ' ✓'}
              </li>
            );
          })}
        </ul>
      )}

      {question.question_type !== 'mcq' && question.correct_answer && (
        <p className="mt-2 text-sm text-green-700">
          <b>{question.question_type === 'true_false' ? 'Answer:' : 'Model answer:'}</b>{' '}
          {question.question_type === 'true_false'
            ? question.correct_answer === 'true'
              ? 'True'
              : 'False'
            : question.correct_answer}
        </p>
      )}

      {question.explanation && <p className="mt-1 text-sm text-gray-600">{question.explanation}</p>}

      {hasProblems && (
        <ul className="mt-3 list-disc rounded-md bg-red-50 py-2 pl-8 pr-3 text-sm text-red-700">
          {question.errors.map((error) => (
            <li key={error}>{error}</li>
          ))}
        </ul>
      )}
    </li>
  );
}

export default QuestionImportPage;
