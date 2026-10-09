<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Staff-facing view of a generated question set.
 *
 * SECURITY: `correct_answer` and `explanation` are deliberately never
 * serialized here. The previous controller returned the raw nested models
 * (`setQuestions.question.currentVersion`), which handed the answer key to
 * any authenticated caller because QuestionVersion has no $hidden fields.
 */
class GeneratedSetResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'directorate_id' => $this->directorate_id,
            'job_role_id' => $this->job_role_id,
            'generated_by' => $this->generated_by,
            'question_count' => $this->question_count,
            'generated_at' => $this->generated_at,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            'questions' => $this->whenLoaded('setQuestions', fn () => $this->setQuestions->map(function ($setQuestion) {
                $version = $setQuestion->question?->currentVersion;

                return [
                    'question_id' => $setQuestion->question_id,
                    'question_version_id' => $setQuestion->question_version_id,
                    'position' => $setQuestion->position,
                    'question_text' => $version?->question_text,
                    'question_type' => $version?->question_type?->value,
                    'options' => $version?->options,
                    'marks' => $version?->marks,
                    'difficulty' => $version?->difficulty?->value,
                    // correct_answer / explanation intentionally omitted.
                ];
            })),
        ];
    }
}
