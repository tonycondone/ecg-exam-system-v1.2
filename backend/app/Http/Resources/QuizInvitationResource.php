<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One candidate on a quiz's list, with their result once submitted. Never
 * includes the access code.
 */
class QuizInvitationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $attempt = $this->relationLoaded('attempt') ? $this->attempt : null;

        return [
            'id' => $this->id,
            'candidate' => [
                'id' => $this->candidate->id,
                'name' => $this->candidate->name,
                'email' => $this->candidate->email,
                'phone' => $this->candidate->phone,
                'staff_id' => $this->candidate->staff_id,
            ],
            'email_status' => $this->email_status,
            'email_error' => $this->email_error,
            'email_sent_at' => $this->email_sent_at,
            'started' => $this->when($this->relationLoaded('attempt'), fn () => $attempt !== null),
            'submitted' => $this->when($this->relationLoaded('attempt'), fn () => $attempt?->submitted_at !== null),
            // Five wrong codes in a row: they can't sign in until a new code.
            'blocked' => $this->isBlocked(),
            // While they are sitting it: progress, time and whether they're still connected.
            'live' => $this->when($this->relationLoaded('attempt'), fn () => $attempt === null || $attempt->submitted_at !== null ? null : [
                'answered' => $attempt->answered_count ?? null,
                'questions' => $attempt->questions_count ?? null,
                'deadline_at' => $attempt->deadline_at,
                'last_seen_at' => $attempt->last_seen_at,
                'extra_minutes' => $attempt->extra_minutes,
                'reopened' => $attempt->reopened_by !== null,
            ]),
            'result' => $this->when($this->relationLoaded('attempt'), fn () => $attempt?->submitted_at === null ? null : [
                'score' => $attempt->score,
                'max_score' => $attempt->max_score,
                'percent' => (float) $attempt->percent,
                'passed' => $attempt->passed,
                'started_at' => $attempt->started_at,
                'submitted_at' => $attempt->submitted_at,
                'submitted_via' => $attempt->submitted_via,
                'reopened' => $attempt->reopened_by !== null,
            ]),
            // The invigilator's test-day notes (never shown to the candidate).
            'notes' => $this->whenLoaded('notes', fn () => $this->notes->map(fn ($note) => [
                'id' => $note->id,
                'body' => $note->body,
                'author' => $note->author?->name,
                'created_at' => $note->created_at,
            ])->values()),
            'created_at' => $this->created_at,
        ];
    }
}
