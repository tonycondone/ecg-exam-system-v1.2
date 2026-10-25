<?php

namespace App\Http\Requests;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class StoreUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', User::class);
    }

    public function messages(): array
    {
        return [
            'directorate_id.required' => 'Choose the directorate they work in.',
            'role.in' => 'Choose Examiner or Exam Moderator. Superadmins (IT) are created with php artisan user:create-superadmin.',
        ];
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'staff_id' => ['nullable', 'string', 'max:50', 'unique:users,staff_id'],
            'password' => ['required', 'string', Password::defaults()],
            // Examiners and exam moderators only (UserRole::canBeAssignedInConsole);
            // each works in exactly one directorate.
            'role' => ['required', 'string', Rule::in(UserRole::assignableInConsole())],
            'directorate_id' => ['required', 'exists:directorates,id'],
            'status' => ['sometimes', 'in:active,inactive'],
        ];
    }
}
