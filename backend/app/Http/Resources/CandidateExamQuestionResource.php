<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Candidate-safe view of a question within an in-progress exam attempt.
 *
 * Deliberately omits `correct_answer` and `explanation` - unlike
 * QuestionVersionResource, which is for admin/reviewer contexts only. Any
 * endpoint serving an ExamAttempt to the candidate who owns it must build
 * its question list from this resource, never QuestionVersionResource.
 */
class CandidateExamQuestionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $version = $this->questionVersion;

        return [
            'id' => $this->question_id,
            'question_text' => $version->question_text,
            'question_type' => $version->question_type->value,
            'options' => $version->options,
            'marks' => $this->marks,
            'difficulty' => $version->difficulty->value,
            'order' => $this->position,
        ];
    }
}
