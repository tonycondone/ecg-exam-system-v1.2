<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

class StoreUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', \App\Models\User::class);
    }

    /**
     * IT admins never belong to a directorate, whatever the form sent.
     */
    protected function prepareForValidation(): void
    {
        if ($this->input('role') === 'it-admin') {
            $this->merge(['directorate_id' => null]);
        }
    }

    public function messages(): array
    {
        return ['directorate_id.required_unless' => 'Choose the directorate they work in.'];
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'staff_id' => ['nullable', 'string', 'max:50', 'unique:users,staff_id'],
            'password' => ['required', 'string', Password::defaults()],
            'role' => ['required', 'in:it-admin,admin,superadmin'],
            // Admins and superadmins each work in exactly one directorate.
            'directorate_id' => ['required_unless:role,it-admin', 'nullable', 'exists:directorates,id'],
            'status' => ['sometimes', 'in:active,inactive'],
        ];
    }
}
