<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A quiz as its exam moderators see it. Never includes questions or answers:
 * those come from the question set page, and candidates get their own view.
 */
class QuizResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'instructions' => $this->instructions,
            'directorate_id' => $this->directorate_id,
            'directorate' => $this->whenLoaded('directorate', fn () => $this->directorate === null ? null : [
                'id' => $this->directorate->id,
                'name' => $this->directorate->name,
            ]),
            'job_role_id' => $this->job_role_id,
            'job_role' => $this->whenLoaded('jobRole', fn () => $this->jobRole === null ? null : [
                'id' => $this->jobRole->id,
                'name' => $this->jobRole->name,
            ]),
            'question_mode' => $this->question_mode,
            'generated_set_id' => $this->generated_set_id,
            'draw_counts' => $this->draw_counts,
            'subject_id' => $this->subject_id,
            'subject' => $this->whenLoaded('subject', fn () => $this->subject === null ? null : [
                'id' => $this->subject->id,
                'name' => $this->subject->name,
            ]),
            // Questions each candidate gets, in either mode.
            'question_count' => $this->questionCount(),
            'question_set' => $this->whenLoaded('questionSet', fn () => $this->questionSet === null ? null : [
                'id' => $this->questionSet->id,
                'question_count' => $this->questionSet->question_count,
                'generated_at' => $this->questionSet->generated_at,
            ]),
            'opens_at' => $this->opens_at,
            'closes_at' => $this->closes_at,
            'duration_minutes' => $this->duration_minutes,
            'pass_mark_percent' => $this->pass_mark_percent,
            'requires_safe_exam_browser' => (bool) $this->requires_safe_exam_browser,
            'status' => $this->status(),
            'candidates_count' => $this->whenCounted('invitations'),
            'codes_to_send' => $this->when(isset($this->codes_to_send_count), fn () => (int) $this->codes_to_send_count),
            'codes_sending' => $this->when(isset($this->codes_sending_count), fn () => (int) $this->codes_sending_count),
            'results' => $this->when(isset($this->submitted_count), fn () => [
                'started' => (int) $this->attempts_count,
                'submitted' => (int) $this->submitted_count,
                'passed' => (int) $this->passed_count,
                'average_percent' => $this->average_percent === null ? null : round((float) $this->average_percent, 1),
            ]),
            'started' => $this->when(isset($this->attempts_count), fn () => $this->attempts_count > 0),
            // Exam lab: candidates blocked by wrong codes right now, and test-day notes.
            'blocked_count' => $this->when(isset($this->blocked_count), fn () => (int) $this->blocked_count),
            'notes_count' => $this->when(isset($this->notes_count), fn () => (int) $this->notes_count),
            'creator' => $this->whenLoaded('creator', fn () => $this->creator === null ? null : [
                'id' => $this->creator->id,
                'name' => $this->creator->name,
            ]),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
