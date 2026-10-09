import { useState } from 'react';
import { useFieldArray, useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { z } from 'zod';
import { useMutation } from '@tanstack/react-query';
import { useNavigate } from 'react-router-dom';
import { createExamBlueprint, validateExamBlueprint } from '@/api/exams';
import { FormField } from '@/components/FormField';
import { Button } from '@/components/Button';
import { useAuth } from '@/hooks/useAuth';
import type { BlueprintValidationResult } from '@/types';

const distributionRowSchema = z.object({
  subject_id: z.coerce.number().min(1, 'Subject is required'),
  difficulty: z.enum(['easy', 'medium', 'hard']),
  count: z.coerce.number().min(1, 'Count must be at least 1'),
});

const blueprintSchema = z.object({
  name: z.string().min(1, 'Name is required'),
  total_questions: z.coerce.number().min(1, 'Total questions must be at least 1'),
  distribution: z.array(distributionRowSchema).min(1, 'Add at least one distribution row'),
});

type BlueprintFormValues = z.infer<typeof blueprintSchema>;

export function ExamBlueprintBuilderPage() {
  const { user } = useAuth();
  const navigate = useNavigate();
  const [validationResult, setValidationResult] = useState<BlueprintValidationResult | null>(
    null,
  );

  const {
    register,
    control,
    handleSubmit,
    getValues,
    formState: { errors },
  } = useForm<BlueprintFormValues>({
    resolver: zodResolver(blueprintSchema),
    defaultValues: {
      name: '',
      total_questions: 10,
      distribution: [{ subject_id: 0, difficulty: 'medium', count: 5 }],
    },
  });

  const { fields, append, remove } = useFieldArray({ control, name: 'distribution' });

  const validateMutation = useMutation({
    mutationFn: (values: BlueprintFormValues) =>
      validateExamBlueprint({ ...values, directorate_id: user?.directorate_id ?? 0 }),
    onSuccess: (result) => setValidationResult(result),
  });

  const createMutation = useMutation({
    mutationFn: (values: BlueprintFormValues) =>
      createExamBlueprint({ ...values, directorate_id: user?.directorate_id ?? 0 }),
    onSuccess: (blueprint) => navigate(`/exam-generation?blueprintId=${blueprint.id}`),
  });

  const handleValidate = () => {
    const values = getValues();
    validateMutation.mutate(values);
  };

  const onSubmit = (values: BlueprintFormValues) => {
    createMutation.mutate(values);
  };

  const canGenerate = validationResult?.valid === true;

  return (
    <div className="mx-auto max-w-3xl">
      <h1 className="mb-6 text-2xl font-bold text-gray-900">Build exam blueprint</h1>

      <form onSubmit={handleSubmit(onSubmit)} className="flex flex-col gap-4" noValidate>
        <FormField label="Blueprint name" htmlFor="name" error={errors.name?.message}>
          <input
            id="name"
            className="rounded-md border border-gray-300 px-3 py-2 text-sm"
            {...register('name')}
          />
        </FormField>

        <FormField
          label="Total questions"
          htmlFor="total_questions"
          error={errors.total_questions?.message}
        >
          <input
            id="total_questions"
            type="number"
            className="rounded-md border border-gray-300 px-3 py-2 text-sm"
            {...register('total_questions')}
          />
        </FormField>

        <div className="rounded-md border border-gray-200 p-3">
          <div className="mb-2 flex items-center justify-between">
            <span className="text-sm font-medium text-gray-700">
              Subject / difficulty distribution
            </span>
            <Button
              type="button"
              variant="secondary"
              onClick={() => append({ subject_id: 0, difficulty: 'medium', count: 1 })}
            >
              Add row
            </Button>
          </div>
          {errors.distribution?.message && (
            <p className="mb-2 text-xs text-red-600">{errors.distribution.message}</p>
          )}
          <div className="flex flex-col gap-2">
            {fields.map((field, index) => (
              <div key={field.id} className="flex items-end gap-2">
                <div className="flex-1">
                  <label className="text-xs text-gray-500">Subject ID</label>
                  <input
                    type="number"
                    className="w-full rounded-md border border-gray-300 px-2 py-1.5 text-sm"
                    {...register(`distribution.${index}.subject_id`)}
                  />
                </div>
                <div className="flex-1">
                  <label className="text-xs text-gray-500">Difficulty</label>
                  <select
                    className="w-full rounded-md border border-gray-300 px-2 py-1.5 text-sm"
                    {...register(`distribution.${index}.difficulty`)}
                  >
                    <option value="easy">easy</option>
                    <option value="medium">medium</option>
                    <option value="hard">hard</option>
                  </select>
                </div>
                <div className="flex-1">
                  <label className="text-xs text-gray-500">Count</label>
                  <input
                    type="number"
                    className="w-full rounded-md border border-gray-300 px-2 py-1.5 text-sm"
                    {...register(`distribution.${index}.count`)}
                  />
                </div>
                <Button type="button" variant="ghost" onClick={() => remove(index)}>
                  Remove
                </Button>
              </div>
            ))}
          </div>
        </div>

        {validationResult && (
          <div
            className={`rounded-md p-3 text-sm ${
              validationResult.valid
                ? 'bg-green-50 text-green-700'
                : 'bg-yellow-50 text-yellow-800'
            }`}
          >
            {validationResult.valid ? (
              <p>This blueprint is valid. There are enough approved questions to generate it.</p>
            ) : (
              <>
                <p className="mb-2 font-medium">
                  Shortfall detected — not enough approved questions for:
                </p>
                <ul className="list-inside list-disc">
                  {validationResult.shortfalls.map((shortfall, idx) => {
                    const label =
                      'subject_id' in shortfall
                        ? `Subject ${shortfall.subject_id}`
                        : 'difficulty' in shortfall
                          ? `Difficulty ${shortfall.difficulty}`
                          : 'Overall pool';
                    return (
                      <li key={idx}>
                        {label}: requested {shortfall.requested ?? shortfall.required}, only{' '}
                        {shortfall.available} available.
                      </li>
                    );
                  })}
                </ul>
              </>
            )}
          </div>
        )}

        <div className="mt-4 flex justify-end gap-2">
          <Button
            type="button"
            variant="secondary"
            isLoading={validateMutation.isPending}
            onClick={handleValidate}
          >
            Validate
          </Button>
          <Button type="submit" isLoading={createMutation.isPending} disabled={!canGenerate}>
            Save blueprint
          </Button>
        </div>
      </form>
    </div>
  );
}

export default ExamBlueprintBuilderPage;
