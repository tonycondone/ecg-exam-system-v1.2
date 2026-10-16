<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'staff_id' => $this->staff_id,
            'role' => $this->role->value,
            'directorate_id' => $this->directorate_id,
            'directorate' => $this->whenLoaded('directorate', fn () => $this->directorate === null ? null : [
                'id' => $this->directorate->id,
                'name' => $this->directorate->name,
            ]),
            'status' => $this->status,
            'locked_at' => $this->locked_at,
            'failed_login_attempts' => $this->failed_login_attempts,
            'must_change_password' => (bool) $this->must_change_password,
            'two_factor_enabled' => $this->hasTwoFactorEnabled(),
            'account_status' => $this->accountStatus(),
            // Only present on lists loaded with User::withLastLogin().
            'last_login_at' => $this->when(
                array_key_exists('last_login_at', $this->resource->getAttributes()),
                fn () => $this->last_login_at ? \Illuminate\Support\Carbon::parse($this->last_login_at)->toIso8601String() : null,
            ),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
