import { useEffect } from 'react';
import { useFieldArray, useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { z } from 'zod';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useNavigate, useParams } from 'react-router-dom';
import { createQuestion, getQuestion, submitQuestionForReview, updateQuestion } from '@/api/questions';
import { FormField } from '@/components/FormField';
import { Button } from '@/components/Button';
import { Spinner } from '@/components/Spinner';
import { useAuth } from '@/hooks/useAuth';
import type { ApiError, DifficultyLevel, QuestionType } from '@/types';

const optionSchema = z.object({
  key: z.string().min(1, 'Required'),
  text: z.string().min(1, 'Option text is required'),
});

const questionSchema = z
  .object({
    directorate_id: z.coerce.number().min(1, 'Directorate is required'),
    job_role_id: z.coerce.number().min(1, 'Job role is required'),
    training_program_id: z.coerce.number().min(1, 'Training program is required'),
    subject_id: z.coerce.number().min(1, 'Subject is required'),
    topic_id: z.coerce.number().min(1, 'Topic is required'),
    question_text: z.string().min(1, 'Question text is required'),
    question_type: z.enum(['mcq', 'true_false', 'essay']),
    options: z.array(optionSchema),
    correct_answer: z.string().min(1, 'Correct answer is required'),
    explanation: z.string().optional(),
    marks: z.coerce.number().min(1, 'Marks must be at least 1'),
    difficulty: z.enum(['easy', 'medium', 'hard']),
  })
  .refine(
    (data) => data.question_type !== 'mcq' || data.options.length >= 2,
    { message: 'MCQ questions need at least 2 options', path: ['options'] },
  );

type QuestionFormValues = z.infer<typeof questionSchema>;

const QUESTION_TYPES: QuestionType[] = ['mcq', 'true_false', 'essay'];
const DIFFICULTIES: DifficultyLevel[] = ['easy', 'medium', 'hard'];

export function QuestionEditorPage() {
  const { id } = useParams<{ id: string }>();
  const { user } = useAuth();
  const isEditing = Boolean(id);
  const navigate = useNavigate();
  const queryClient = useQueryClient();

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
    formState: { errors, isSubmitting },
  } = useForm<QuestionFormValues>({
    resolver: zodResolver(questionSchema),
    defaultValues: {
      directorate_id: user?.directorate_id ?? 0,
      job_role_id: user?.job_role_id ?? 0,
      training_program_id: user?.training_program_id ?? 0,
      subject_id: 0,
      topic_id: 0,
      question_text: '',
      question_type: 'mcq',
      options: [
        { key: 'A', text: '' },
        { key: 'B', text: '' },
      ],
      correct_answer: '',
      explanation: '',
      marks: 1,
      difficulty: 'medium',
    },
  });

  const { fields, append, remove } = useFieldArray({ control, name: 'options' });
  const questionType = watch('question_type');

  useEffect(() => {
    if (existingQuestion) {
      reset({
        directorate_id: existingQuestion.directorate_id ?? user?.directorate_id ?? 0,
        job_role_id: existingQuestion.job_role_id ?? user?.job_role_id ?? 0,
        training_program_id:
          existingQuestion.training_program_id ?? user?.training_program_id ?? 0,
        subject_id: existingQuestion.subject_id,
        topic_id: existingQuestion.topic_id,
        question_text: existingQuestion.question_text ?? '',
        question_type: existingQuestion.question_type ?? 'mcq',
        options: existingQuestion.options ?? [],
        correct_answer: existingQuestion.correct_answer ?? '',
        explanation: existingQuestion.explanation ?? '',
        marks: existingQuestion.marks ?? 1,
        difficulty: existingQuestion.difficulty ?? 'medium',
      });
    }
  }, [existingQuestion, reset, user]);

  const saveMutation = useMutation({
    mutationFn: (values: QuestionFormValues) =>
      isEditing ? updateQuestion(Number(id), values) : createQuestion(values),
    onSuccess: (question) => {
      void queryClient.invalidateQueries({ queryKey: ['questions'] });
      navigate(`/questions/${question.id}`, { replace: true });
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

  const onSubmit = (values: QuestionFormValues) => {
    saveMutation.mutate(values);
  };

  if (isEditing && isLoading) {
    return <Spinner label="Loading question…" />;
  }

  return (
    <div className="mx-auto max-w-2xl">
      <h1 className="mb-6 text-2xl font-bold text-gray-900">
        {isEditing ? 'Edit question' : 'New question'}
      </h1>

      <form onSubmit={handleSubmit(onSubmit)} className="flex flex-col gap-4" noValidate>
        <div className="grid grid-cols-2 gap-4">
          <FormField
            label="Directorate ID"
            htmlFor="directorate_id"
            error={errors.directorate_id?.message}
          >
            <input
              id="directorate_id"
              type="number"
              className="rounded-md border border-gray-300 px-3 py-2 text-sm"
              {...register('directorate_id')}
            />
          </FormField>
          <FormField label="Job Role ID" htmlFor="job_role_id" error={errors.job_role_id?.message}>
            <input
              id="job_role_id"
              type="number"
              className="rounded-md border border-gray-300 px-3 py-2 text-sm"
              {...register('job_role_id')}
            />
          </FormField>
        </div>
        <div className="grid grid-cols-2 gap-4">
          <FormField
            label="Training Program ID"
            htmlFor="training_program_id"
            error={errors.training_program_id?.message}
          >
            <input
              id="training_program_id"
              type="number"
              className="rounded-md border border-gray-300 px-3 py-2 text-sm"
              {...register('training_program_id')}
            />
          </FormField>
          <FormField label="Subject ID" htmlFor="subject_id" error={errors.subject_id?.message}>
            <input
              id="subject_id"
              type="number"
              className="rounded-md border border-gray-300 px-3 py-2 text-sm"
              {...register('subject_id')}
            />
          </FormField>
        </div>
        <div className="grid grid-cols-2 gap-4">
          <FormField label="Topic ID" htmlFor="topic_id" error={errors.topic_id?.message}>
            <input
              id="topic_id"
              type="number"
              className="rounded-md border border-gray-300 px-3 py-2 text-sm"
              {...register('topic_id')}
            />
          </FormField>
        </div>

        <FormField
          label="Question text"
          htmlFor="question_text"
          error={errors.question_text?.message}
        >
          <textarea
            id="question_text"
            rows={3}
            className="rounded-md border border-gray-300 px-3 py-2 text-sm"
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
            className="rounded-md border border-gray-300 px-3 py-2 text-sm"
            {...register('question_type')}
          >
            {QUESTION_TYPES.map((type) => (
              <option key={type} value={type}>
                {type}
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
                  className="w-20 rounded-md border border-gray-300 px-2 py-1.5 text-sm"
                  {...register(`options.${index}.key`)}
                />
                <input
                  placeholder="Option text"
                  className="flex-1 rounded-md border border-gray-300 px-2 py-1.5 text-sm"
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
              : questionType === 'true_false'
                ? 'Enter "true" or "false"'
                : 'Enter a model answer for grading reference'
          }
        >
          <input
            id="correct_answer"
            className="rounded-md border border-gray-300 px-3 py-2 text-sm"
            {...register('correct_answer')}
          />
        </FormField>

        <FormField label="Explanation (optional)" htmlFor="explanation">
          <textarea
            id="explanation"
            rows={2}
            className="rounded-md border border-gray-300 px-3 py-2 text-sm"
            {...register('explanation')}
          />
        </FormField>

        <div className="grid grid-cols-2 gap-4">
          <FormField label="Marks" htmlFor="marks" error={errors.marks?.message}>
            <input
              id="marks"
              type="number"
              className="rounded-md border border-gray-300 px-3 py-2 text-sm"
              {...register('marks')}
            />
          </FormField>
          <FormField label="Difficulty" htmlFor="difficulty" error={errors.difficulty?.message}>
            <select
              id="difficulty"
              className="rounded-md border border-gray-300 px-3 py-2 text-sm"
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

        <div className="mt-4 flex justify-end gap-2">
          {isEditing && existingQuestion?.status === 'draft' && (
            <Button
              type="button"
              variant="secondary"
              isLoading={submitForReviewMutation.isPending}
              onClick={() => submitForReviewMutation.mutate()}
            >
              Submit for review
            </Button>
          )}
          <Button type="submit" isLoading={isSubmitting || saveMutation.isPending}>
            Save question
          </Button>
        </div>
      </form>
    </div>
  );
}

export default QuestionEditorPage;
