<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One candidate on a quiz's list. Never includes the access code.
 */
class QuizInvitationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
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
            'started' => $this->when($this->relationLoaded('attempt'), fn () => $this->attempt !== null),
            'created_at' => $this->created_at,
        ];
    }
}
