<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class QuestionVersionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'question_id' => $this->question_id,
            'version_number' => $this->version_number,
            'question_text' => $this->question_text,
            'question_type' => $this->question_type->value,
            'options' => $this->options,
            // Only authors and reviewers ever reach this resource (see
            // QuestionPolicy), so the answer key is included.
            'correct_answer' => $this->correct_answer,
            'marks' => $this->marks,
            'difficulty' => $this->difficulty->value,
            'explanation' => $this->explanation,
            'created_by' => $this->created_by,
            'created_at' => $this->created_at,
        ];
    }
}
