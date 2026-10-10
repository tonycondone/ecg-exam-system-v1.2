<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CohortResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'training_program_id' => $this->training_program_id,
            'name' => $this->name,
            'candidates_count' => $this->whenCounted('users'),
            'training_program' => $this->whenLoaded('trainingProgram', fn () => [
                'id' => $this->trainingProgram->id,
                'name' => $this->trainingProgram->name,
            ]),
            'users' => $this->whenLoaded('users', fn () => $this->users->map(fn ($user) => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
            ])),
            'created_at' => $this->created_at,
        ];
    }
}
