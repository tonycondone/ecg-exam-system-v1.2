import { useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { z } from 'zod';
import { useNavigate } from 'react-router-dom';
import { useQuery } from '@tanstack/react-query';
import { isApiError } from '@/api/error';
import { listTrainingPrograms } from '@/api/programs';
import { useCreateExam } from '@/features/exams/useExams';
import { FormField } from '@/components/FormField';
import { Button } from '@/components/Button';
import { PageHeader } from '@/components/PageHeader';
import { inputClassName } from '@/utils/ui';

const examSchema = z.object({
  training_program_id: z.coerce.number().int().positive('Training program is required'),
  name: z.string().min(1, 'Name is required'),
  duration_minutes: z.coerce.number().int().min(1, 'Duration must be at least 1 minute'),
  pass_mark: z.coerce.number().int().min(0, 'Pass mark cannot be negative'),
  scheduled_at: z.string().optional(),
});

type ExamFormValues = z.infer<typeof examSchema>;

export function NewExamPage() {
  const navigate = useNavigate();
  const createExam = useCreateExam();

  const { data: programs } = useQuery({
    queryKey: ['programs'],
    queryFn: listTrainingPrograms,
  });

  const {
    register,
    handleSubmit,
    setError,
    formState: { errors },
  } = useForm<ExamFormValues>({
    resolver: zodResolver(examSchema),
    defaultValues: {
      training_program_id: 0,
      name: '',
      duration_minutes: 60,
      pass_mark: 50,
      scheduled_at: '',
    },
  });

  const onSubmit = (values: ExamFormValues) => {
    createExam.mutate(
      {
        training_program_id: values.training_program_id,
        name: values.name,
        duration_minutes: values.duration_minutes,
        pass_mark: values.pass_mark,
        scheduled_at: values.scheduled_at || undefined,
      },
      {
        onSuccess: (exam) => navigate(`/exam-generation?examId=${exam.id}`),
        onError: (error) => {
          if (isApiError(error) && error.errors) {
            Object.entries(error.errors).forEach(([field, messages]) => {
              const key = field === 'name' ? 'name' : field;
              setError(key as keyof ExamFormValues, { message: messages[0] });
            });
          }
        },
      },
    );
  };

  return (
    <div className="mx-auto max-w-2xl">
      <PageHeader title="New exam" />

      <form onSubmit={handleSubmit(onSubmit)} className="flex flex-col gap-4" noValidate>
        <FormField
          label="Training program"
          htmlFor="training_program_id"
          error={errors.training_program_id?.message}
        >
          <select
            id="training_program_id"
            className={inputClassName}
            {...register('training_program_id')}
          >
            <option value={0}>Select a training program</option>
            {programs?.map((program) => (
              <option key={program.id} value={program.id}>
                {program.name}
              </option>
            ))}
          </select>
        </FormField>

        <FormField label="Exam name" htmlFor="name" error={errors.name?.message}>
          <input id="name" className={inputClassName} {...register('name')} />
        </FormField>

        <div className="grid grid-cols-2 gap-4">
          <FormField
            label="Duration (minutes)"
            htmlFor="duration_minutes"
            error={errors.duration_minutes?.message}
          >
            <input
              id="duration_minutes"
              type="number"
              className={inputClassName}
              {...register('duration_minutes')}
            />
          </FormField>

          <FormField label="Pass mark (%)" htmlFor="pass_mark" error={errors.pass_mark?.message}>
            <input
              id="pass_mark"
              type="number"
              className={inputClassName}
              {...register('pass_mark')}
            />
          </FormField>
        </div>

        <FormField
          label="Scheduled at (optional)"
          htmlFor="scheduled_at"
          error={errors.scheduled_at?.message}
        >
          <input
            id="scheduled_at"
            type="datetime-local"
            className={inputClassName}
            {...register('scheduled_at')}
          />
        </FormField>

        {createExam.isError && !isApiError(createExam.error) && (
          <p className="text-xs text-red-600" role="alert">
            Creating the exam failed unexpectedly. Please try again.
          </p>
        )}

        <div className="mt-2 flex justify-end gap-2">
          <Button type="button" variant="secondary" onClick={() => navigate('/exams')}>
            Cancel
          </Button>
          <Button type="submit" isLoading={createExam.isPending}>
            Create exam (draft)
          </Button>
        </div>
      </form>
    </div>
  );
}

export default NewExamPage;
