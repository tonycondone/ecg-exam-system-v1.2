import { useState } from 'react';
import { useMutation, useQuery } from '@tanstack/react-query';
import { useSearchParams } from 'react-router-dom';
import { generateExamFromBlueprint, listExamBlueprints } from '@/api/exams';
import { Button } from '@/components/Button';
import { Spinner } from '@/components/Spinner';
import { PageHeader } from '@/components/PageHeader';
import { inputClassName } from '@/utils/ui';
import type { ExamSummary } from '@/types';

export function ExamGenerationPage() {
  const [searchParams] = useSearchParams();
  const initialBlueprintId = searchParams.get('blueprintId');
  const [selectedBlueprintId, setSelectedBlueprintId] = useState<number | null>(
    initialBlueprintId ? Number(initialBlueprintId) : null,
  );
  const [generatedExam, setGeneratedExam] = useState<ExamSummary | null>(null);

  const { data: blueprints, isLoading } = useQuery({
    queryKey: ['exam-blueprints'],
    queryFn: listExamBlueprints,
  });

  const generateMutation = useMutation({
    mutationFn: (blueprintId: number) => generateExamFromBlueprint(blueprintId),
    onSuccess: (exam) => setGeneratedExam(exam),
  });

  const onSelect = (rawValue: string) => {
    // An empty value means "no selection" — Number('') === 0, which would
    // otherwise pass the falsy check wrongly as a (nonexistent) blueprint 0.
    setSelectedBlueprintId(rawValue === '' ? null : Number(rawValue));
  };

  return (
    <div className="mx-auto max-w-2xl">
      <PageHeader title="Generate exam" />

      {isLoading ? (
        <Spinner label="Loading blueprints…" />
      ) : (
        <div className="flex flex-col gap-4">
          <div>
            <label htmlFor="blueprint" className="mb-1 block text-sm font-medium text-gray-700">
              Select a blueprint
            </label>
            <select
              id="blueprint"
              value={selectedBlueprintId ?? ''}
              onChange={(event) => onSelect(event.target.value)}
              className={`w-full ${inputClassName}`}
            >
              <option value="" disabled>
                Choose a blueprint…
              </option>
              {blueprints?.map((blueprint) => (
                <option key={blueprint.id} value={blueprint.id}>
                  {blueprint.name} ({blueprint.total_questions} questions)
                </option>
              ))}
            </select>
          </div>

          <Button
            disabled={!selectedBlueprintId}
            isLoading={generateMutation.isPending}
            onClick={() => selectedBlueprintId && generateMutation.mutate(selectedBlueprintId)}
          >
            Generate exam from blueprint
          </Button>

          {generateMutation.isError && (
            <p className="text-sm text-red-600" role="alert">
              Failed to generate exam. Please check the blueprint has enough approved questions.
            </p>
          )}

          {generatedExam && (
            <div className="rounded-md border border-green-200 bg-green-50 p-4">
              <h2 className="mb-2 font-semibold text-green-800">Exam generated successfully</h2>
              <dl className="grid grid-cols-2 gap-2 text-sm text-green-800">
                <dt className="font-medium">Title</dt>
                <dd>{generatedExam.title}</dd>
                <dt className="font-medium">Questions</dt>
                <dd>{generatedExam.question_count}</dd>
                <dt className="font-medium">Total marks</dt>
                <dd>{generatedExam.total_marks}</dd>
                <dt className="font-medium">Status</dt>
                <dd className="capitalize">{generatedExam.status}</dd>
              </dl>
            </div>
          )}
        </div>
      )}
    </div>
  );
}

export default ExamGenerationPage;
