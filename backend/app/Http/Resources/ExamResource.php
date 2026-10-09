<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ExamResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $questionsLoaded = $this->relationLoaded('examQuestions');
        $totalMarks = $questionsLoaded ? $this->examQuestions->sum('marks') : null;

        return [
            'id' => $this->id,
            'training_program_id' => $this->training_program_id,
            'cohort_id' => $this->cohort_id,
            'name' => $this->name,
            'title' => $this->name,
            'duration_minutes' => $this->duration_minutes,
            'pass_mark' => $this->pass_mark,
            'status' => $this->status->value,
            'scheduled_at' => $this->scheduled_at,
            'starts_at' => $this->scheduled_at,
            'ends_at' => $this->scheduled_at?->copy()->addMinutes($this->duration_minutes),
            'created_by' => $this->created_by,
            'question_count' => $this->whenCounted('examQuestions'),
            'total_marks' => $totalMarks,
            'questions' => $this->whenLoaded('examQuestions', fn () => $this->examQuestions->map(fn ($eq) => [
                'id' => $eq->id,
                'question_id' => $eq->question_id,
                'question_version_id' => $eq->question_version_id,
                'position' => $eq->position,
                'marks' => $eq->marks,
            ])),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
