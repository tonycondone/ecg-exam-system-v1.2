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

    /**
     * Superadmins (IT) and invigilators never belong to a directorate,
     * whatever the form sent.
     */
    protected function prepareForValidation(): void
    {
        $role = UserRole::tryFrom((string) $this->input('role'));
        if ($role !== null && ! $role->needsDirectorate()) {
            $this->merge(['directorate_id' => null]);
        }
    }

    public function messages(): array
    {
        return [
            'directorate_id.required_unless' => 'Choose the directorate they work in.',
            'role.in' => 'Choose Superadmin (IT), Exam Moderator, Examiner or Invigilator.',
        ];
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'staff_id' => ['nullable', 'string', 'max:50', 'unique:users,staff_id,NULL,id'],
            'password' => ['required', 'string', Password::defaults()],
            'role' => ['required', 'string', Rule::in(UserRole::assignableInConsole())],
            // Examiners and exam moderators each work in exactly one directorate.
            'directorate_id' => ['required_unless:role,superadmin,invigilator', 'nullable', 'exists:directorates,id'],
            'status' => ['sometimes', 'in:active,inactive'],
            'must_change_password' => ['prohibited'],
        ];
    }
}
