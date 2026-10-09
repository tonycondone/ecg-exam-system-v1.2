<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Staff/reviewer-facing question shape (admin-only endpoints: QuestionPolicy
 * gates viewAny/view to admin, superadmin, it-admin - candidates never reach
 * this resource, so the version's correct_answer/explanation may be exposed).
 *
 * The version fields are flattened onto the question so the SPA's tables and
 * editor can read `question.question_text`, `question.marks`, etc. without
 * digging into `current_version`; the nested `current_version` object is
 * still emitted for callers that prefer the structured form.
 */
class QuestionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $version = $this->relationLoaded('currentVersion') ? $this->currentVersion : null;

        return [
            'id' => $this->id,
            'directorate_id' => $this->directorate_id,
            'job_role_id' => $this->job_role_id,
            'training_program_id' => $this->training_program_id,
            'subject_id' => $this->subject_id,
            'topic_id' => $this->topic_id,
            'created_by' => $this->created_by,
            'status' => $this->status->value,

            // Flattened from current_version for list rendering.
            'question_text' => $version?->question_text,
            'question_type' => $version?->question_type?->value,
            'options' => $version?->options,
            'correct_answer' => $version?->correct_answer,
            'marks' => $version?->marks,
            'difficulty' => $version?->difficulty?->value,
            'explanation' => $version?->explanation,

            'current_version' => $version === null ? null : new QuestionVersionResource($version),

            'subject' => $this->whenLoaded('subject', fn () => $this->subject === null ? null : [
                'id' => $this->subject->id,
                'name' => $this->subject->name,
            ]),
            'topic' => $this->whenLoaded('topic', fn () => $this->topic === null ? null : [
                'id' => $this->topic->id,
                'name' => $this->topic->name,
            ]),
            // The SPA approval queue renders `author.name`; `created_by` alone
            // would force N+1 name lookups client-side.
            'author' => $this->whenLoaded('creator', fn () => $this->creator === null ? null : [
                'id' => $this->creator->id,
                'name' => $this->creator->name,
            ]),

            'submitted_at' => $this->submitted_at,
            'approved_at' => $this->approved_at,
            'rejected_at' => $this->rejected_at,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
