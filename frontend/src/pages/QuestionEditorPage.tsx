import { useEffect, useState } from 'react';
import { useFieldArray, useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { z } from 'zod';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useLocation, useNavigate, useParams } from 'react-router-dom';
import { createQuestion, getQuestion, submitQuestionForReview, updateQuestion } from '@/api/questions';
import { FormField } from '@/components/FormField';
import { inputClassName } from '@/utils/ui';
import { Button } from '@/components/Button';
import { Spinner } from '@/components/Spinner';
import { useAuth } from '@/hooks/useAuth';
import { usePermissions } from '@/hooks/usePermissions';
import { ReviewActions } from '@/features/approvals/ReviewActions';
import { useArchiveQuestion, useRestoreQuestion } from '@/features/questions/useQuestionPipeline';
import { useDirectorates, useJobRoles, useSubjects } from '@/features/taxonomy/useTaxonomy';
import type { ApiError, DifficultyLevel, QuestionType } from '@/types';

const optionSchema = z.object({
  key: z.string().min(1, 'Required'),
  text: z.string().min(1, 'Option text is required'),
});

const questionSchema = z
  .object({
    directorate_id: z.coerce.number().min(1, 'Choose a directorate'),
    job_role_id: z.coerce.number().min(1, 'Choose a job role'),
    subject_id: z.coerce.number().min(1, 'Choose a subject'),
    question_text: z.string().min(1, 'Question text is required'),
    question_type: z.enum(['mcq', 'true_false']),
    options: z.array(optionSchema),
    correct_answer: z.string().min(1, 'Correct answer is required'),
    explanation: z.string().optional(),
    difficulty: z.enum(['easy', 'medium', 'hard']),
  })
  .refine(
    (data) => data.question_type !== 'mcq' || data.options.length >= 2,
    { message: 'MCQ questions need at least 2 options', path: ['options'] },
  );

// The form holds raw input (the selects give strings); the schema turns it
// into these values. Zod 4 types the two sides separately.
type QuestionFormInput = z.input<typeof questionSchema>;
type QuestionFormValues = z.output<typeof questionSchema>;

// Multiple choice and true/false only; written-answer (essay) questions aren't used.
const QUESTION_TYPES: QuestionType[] = ['mcq', 'true_false'];
const QUESTION_TYPE_LABELS: Record<QuestionType, string> = { mcq: 'Multiple choice', true_false: 'True or false' };
const DIFFICULTIES: DifficultyLevel[] = ['easy', 'medium', 'hard'];
// Fields that show their own error message under the input.
const FORM_FIELDS = ['directorate_id', 'job_role_id', 'subject_id', 'question_text', 'question_type', 'options', 'correct_answer', 'difficulty'];

export function QuestionEditorPage() {
  const { id } = useParams<{ id: string }>();
  const { user } = useAuth();
  const permissions = usePermissions();
  const isEditing = Boolean(id);
  const navigate = useNavigate();
  const location = useLocation();
  const queryClient = useQueryClient();
  // "Changes saved." after a save; a new question arrives here with its own notice.
  const [notice, setNotice] = useState<string | null>(
    (location.state as { notice?: string } | null)?.notice ?? null,
  );

  const { data: existingQuestion, isLoading } = useQuery({
    queryKey: ['questions', id],
    queryFn: () => getQuestion(Number(id)),
    enabled: isEditing,
  });

  const {
    register,
    control,
    handleSubmit,
    watch,
    reset,
    setError,
    setValue,
    formState: { errors, isSubmitting, isDirty },
  } = useForm<QuestionFormInput, unknown, QuestionFormValues>({
    resolver: zodResolver(questionSchema),
    defaultValues: {
      directorate_id: user?.directorate_id ?? 0,
      job_role_id: 0,
      subject_id: 0,
      question_text: '',
      question_type: 'mcq',
      options: [
        { key: 'A', text: '' },
        { key: 'B', text: '' },
      ],
      correct_answer: '',
      explanation: '',
      difficulty: 'medium',
    },
  });

  const { fields, append, remove } = useFieldArray({ control, name: 'options' });
  const questionType = watch('question_type');

  // Directorate -> Job role -> Subject: each list depends on the one before.
  const directorateId = Number(watch('directorate_id')) || null;
  const jobRoleId = Number(watch('job_role_id')) || null;
  const { data: directorates = [] } = useDirectorates();
  const { data: jobRoles = [], isFetching: loadingJobRoles } = useJobRoles(directorateId);
  const { data: subjects = [], isFetching: loadingSubjects } = useSubjects(jobRoleId);
  // Admins and superadmins write questions for their own directorate only.
  const directorateFixed = !!user?.directorate_id;

  useEffect(() => {
    if (existingQuestion) {
      reset({
        directorate_id: existingQuestion.directorate_id ?? user?.directorate_id ?? 0,
        job_role_id: existingQuestion.job_role_id ?? 0,
        subject_id: existingQuestion.subject_id,
        question_text: existingQuestion.question_text ?? '',
        question_type: existingQuestion.question_type ?? 'mcq',
        options: existingQuestion.options ?? [],
        correct_answer: existingQuestion.correct_answer ?? '',
        explanation: existingQuestion.explanation ?? '',
        difficulty: existingQuestion.difficulty ?? 'medium',
      });
    }
  }, [existingQuestion, reset, user]);

  const saveMutation = useMutation({
    mutationFn: (values: QuestionFormValues) =>
      isEditing ? updateQuestion(Number(id), values) : createQuestion(values),
    onMutate: () => setNotice(null),
    onSuccess: (question) => {
      void queryClient.invalidateQueries({ queryKey: ['questions'] });
      if (isEditing) {
        // Stay on the page; the reloaded question resets the form.
        setNotice('Changes saved.');
      } else {
        navigate(`/questions/${question.id}`, {
          replace: true,
          state: { notice: 'Question saved as a draft. Submit it for review when it is ready.' },
        });
      }
    },
    onError: (error: ApiError) => {
      if (error.errors) {
        Object.entries(error.errors).forEach(([field, messages]) => {
          setError(field as keyof QuestionFormValues, { message: messages[0] });
        });
      }
    },
  });

  const submitForReviewMutation = useMutation({
    mutationFn: () => submitQuestionForReview(Number(id)),
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: ['questions'] });
      navigate('/questions');
    },
  });

  const archiveMutation = useArchiveQuestion();
  const restoreMutation = useRestoreQuestion();

  const onSubmit = (values: QuestionFormValues) => {
    saveMutation.mutate(values);
  };

  if (isEditing && isLoading) {
    return <Spinner label="Loading question…" />;
  }

  const awaitingMyReview = existingQuestion?.status === 'pending' && permissions.canApprove();
  const isAuthor = existingQuestion?.created_by === user?.id;
  const canArchive = isEditing && permissions.isModerator();
  const lifecycleError = (archiveMutation.error ?? restoreMutation.error) as ApiError | null;
  // A refusal the form can't show next to a field (no permission, a server
  // error, a problem with one option...) is shown above the buttons instead.
  const saveError = saveMutation.error as ApiError | null;
  const saveErrorUnshown =
    saveError && !Object.keys(saveError.errors ?? {}).some((field) => FORM_FIELDS.includes(field));
  return (
    <div className="mx-auto max-w-2xl">
      <h1 className="mb-6 text-2xl font-bold text-gray-900">
        {isEditing ? 'Edit question' : 'New question'}
      </h1>

      {awaitingMyReview && existingQuestion && (
        <div className="mb-6 flex flex-wrap items-center justify-between gap-3 rounded-lg border border-yellow-200 bg-yellow-50 p-4">
          <p className="text-sm text-yellow-900">
            <b>Waiting for your review.</b>{' '}
            {existingQuestion.author?.name ? `Written by ${existingQuestion.author.name}.` : ''}
          </p>
          <ReviewActions questionId={existingQuestion.id} onDone={() => navigate('/approvals')} />
        </div>
      )}

      <form onSubmit={handleSubmit(onSubmit)} className="flex flex-col gap-4" noValidate>
        <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
          <FormField
            label="Directorate"
            htmlFor="directorate_id"
            error={errors.directorate_id?.message}
          >
            <select
              id="directorate_id"
              className={inputClassName}
              {...(directorateFixed || isEditing
                ? { disabled: true, value: directorateId ?? 0 }
                : register('directorate_id', {
                    onChange: () => {
                      setValue('job_role_id', 0);
                      setValue('subject_id', 0);
                    },
                  }))}
            >
              <option value={0}>Choose a directorate</option>
              {directorates.map((directorate) => (
                <option key={directorate.id} value={directorate.id}>
                  {directorate.name}
                </option>
              ))}
            </select>
          </FormField>
          <FormField label="Job role" htmlFor="job_role_id" error={errors.job_role_id?.message}>
            <select
              id="job_role_id"
              className={inputClassName}
              {...(!directorateId || isEditing
                ? { disabled: true, value: jobRoleId ?? 0 }
                : register('job_role_id', { onChange: () => setValue('subject_id', 0) }))}
            >
              <option value={0}>
                {!directorateId
                  ? 'Choose a directorate first'
                  : loadingJobRoles
                    ? 'Loading…'
                    : jobRoles.length === 0
                      ? 'No job roles yet'
                      : 'Choose a job role'}
              </option>
              {jobRoles.map((jobRole) => (
                <option key={jobRole.id} value={jobRole.id}>
                  {jobRole.name}
                </option>
              ))}
            </select>
          </FormField>
          <FormField label="Subject" htmlFor="subject_id" error={errors.subject_id?.message}>
            <select
              id="subject_id"
              className={inputClassName}
              {...(!jobRoleId || isEditing
                ? { disabled: true, value: Number(watch('subject_id')) || 0 }
                : register('subject_id'))}
            >
              <option value={0}>
                {!jobRoleId
                  ? 'Choose a job role first'
                  : loadingSubjects
                    ? 'Loading…'
                    : subjects.length === 0
                      ? 'No subjects yet'
                      : 'Choose a subject'}
              </option>
              {subjects.map((subject) => (
                <option key={subject.id} value={subject.id}>
                  {subject.name}
                </option>
              ))}
            </select>
          </FormField>
        </div>
        {isEditing ? (
          <p className="-mt-2 text-xs text-gray-500">
            A question stays filed under the directorate, job role and subject it was created in.
          </p>
        ) : (
          jobRoleId &&
          !loadingSubjects &&
          subjects.length === 0 && (
            <p className="-mt-2 text-xs text-gray-500">
              This job role has no subjects yet. A Superadmin (IT) adds them on the Job roles page.
            </p>
          )
        )}

        <FormField
          label="Question text"
          htmlFor="question_text"
          error={errors.question_text?.message}
        >
          <textarea
            id="question_text"
            rows={3}
            className={`${inputClassName}`}
            {...register('question_text')}
          />
        </FormField>

        <FormField
          label="Question type"
          htmlFor="question_type"
          error={errors.question_type?.message}
        >
          <select
            id="question_type"
            className={`${inputClassName}`}
            {...register('question_type')}
          >
            {QUESTION_TYPES.map((type) => (
              <option key={type} value={type}>
                {QUESTION_TYPE_LABELS[type]}
              </option>
            ))}
          </select>
        </FormField>

        {questionType === 'mcq' && (
          <div className="flex flex-col gap-2 rounded-md border border-gray-200 p-3">
            <div className="flex items-center justify-between">
              <span className="text-sm font-medium text-gray-700">Options</span>
              <Button
                type="button"
                variant="secondary"
                onClick={() => append({ key: '', text: '' })}
              >
                Add option
              </Button>
            </div>
            {errors.options?.message && (
              <p className="text-xs text-red-600">{errors.options.message}</p>
            )}
            {fields.map((field, index) => (
              <div key={field.id} className="flex gap-2">
                <input
                  placeholder="Key (e.g. A)"
                  className="w-16 shrink-0 rounded-md border border-gray-300 px-2 py-1.5 text-sm sm:w-20"
                  {...register(`options.${index}.key`)}
                />
                <input
                  placeholder="Option text"
                  className="min-w-0 flex-1 rounded-md border border-gray-300 px-2 py-1.5 text-sm"
                  {...register(`options.${index}.text`)}
                />
                <Button type="button" variant="ghost" onClick={() => remove(index)}>
                  Remove
                </Button>
              </div>
            ))}
          </div>
        )}

        <FormField
          label="Correct answer"
          htmlFor="correct_answer"
          error={errors.correct_answer?.message}
          hint={
            questionType === 'mcq'
              ? 'Enter the key of the correct option (e.g. A)'
              : 'Enter "true" or "false"'
          }
        >
          <input
            id="correct_answer"
            className={`${inputClassName}`}
            {...register('correct_answer')}
          />
        </FormField>

        <FormField label="Explanation (optional)" htmlFor="explanation">
          <textarea
            id="explanation"
            rows={2}
            className={`${inputClassName}`}
            {...register('explanation')}
          />
        </FormField>

        <div className="grid grid-cols-2 gap-4">
          <FormField label="Difficulty" htmlFor="difficulty" error={errors.difficulty?.message}>
            <select
              id="difficulty"
              className={`${inputClassName}`}
              {...register('difficulty')}
            >
              {DIFFICULTIES.map((level) => (
                <option key={level} value={level}>
                  {level}
                </option>
              ))}
            </select>
          </FormField>
        </div>

        {lifecycleError && (
          <p className="text-sm text-red-700" role="alert">
            {lifecycleError.message}
          </p>
        )}
        {saveErrorUnshown && (
          <p className="text-sm text-red-700" role="alert">
            Not saved: {saveError.message}
          </p>
        )}
        {notice && !isDirty && (
          <p className="text-sm text-green-700" role="status">
            {notice}
          </p>
        )}
        <div className="mt-4 flex flex-wrap justify-end gap-2">
          {/* Superadmins take reviewed questions out of the bank, or put them back. */}
          {canArchive && (existingQuestion?.status === 'approved' || existingQuestion?.status === 'rejected') && (
            <Button
              type="button"
              variant="danger"
              className="mr-auto"
              isLoading={archiveMutation.isPending}
              onClick={() => {
                if (window.confirm('Archive this question? It leaves the bank and can no longer be drawn into question sets. You can restore it later.')) {
                  archiveMutation.mutate(Number(id));
                }
              }}
            >
              Archive
            </Button>
          )}
          {canArchive && existingQuestion?.status === 'archived' && (
            <Button
              type="button"
              variant="secondary"
              className="mr-auto"
              isLoading={restoreMutation.isPending}
              onClick={() => restoreMutation.mutate(Number(id))}
            >
              Restore
            </Button>
          )}
          {/* Only the author sends their own draft for review. */}
          {isEditing && existingQuestion?.status === 'draft' && isAuthor && (
            <Button
              type="button"
              variant="secondary"
              isLoading={submitForReviewMutation.isPending}
              onClick={() => submitForReviewMutation.mutate()}
            >
              Submit for review
            </Button>
          )}
          <Button
            type="submit"
            isLoading={isSubmitting || saveMutation.isPending}
            // Nothing to save until something on an existing question changes.
            disabled={isEditing && !isDirty}
            title={isEditing && !isDirty ? 'No changes to save' : undefined}
          >
            Save question
          </Button>
        </div>
      </form>
    </div>
  );
}

export default QuestionEditorPage;
