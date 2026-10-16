<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A randomly drawn set of approved questions. Only superadmins of the set's
 * directorate can see a set (GeneratedSetPolicy), and they are the people
 * who approve these questions, so the answer key is included: the set is
 * used to prepare a paper and its marking scheme.
 *
 * Each question is shown as the version frozen when the set was drawn
 * (question_version_id), not its current version, so later edits never
 * change an existing set.
 */
class GeneratedSetResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'directorate_id' => $this->directorate_id,
            'job_role_id' => $this->job_role_id,
            'job_role' => $this->whenLoaded('jobRole', fn () => $this->jobRole === null ? null : [
                'id' => $this->jobRole->id,
                'name' => $this->jobRole->name,
            ]),
            'generated_by' => $this->generated_by,
            'generator' => $this->whenLoaded('generator', fn () => $this->generator === null ? null : [
                'id' => $this->generator->id,
                'name' => $this->generator->name,
            ]),
            'question_count' => $this->question_count,
            'generated_at' => $this->generated_at,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            'questions' => $this->whenLoaded('setQuestions', fn () => $this->setQuestions->map(function ($setQuestion) {
                $version = $setQuestion->questionVersion;

                return [
                    'question_id' => $setQuestion->question_id,
                    'question_version_id' => $setQuestion->question_version_id,
                    'position' => $setQuestion->position,
                    'subject' => $setQuestion->question?->subject?->name,
                    'question_text' => $version?->question_text,
                    'question_type' => $version?->question_type?->value,
                    'options' => $version?->options,
                    'correct_answer' => $version?->correct_answer,
                    'explanation' => $version?->explanation,
                    'marks' => $version?->marks,
                    'difficulty' => $version?->difficulty?->value,
                ];
            })),
        ];
    }
}
