<?php

namespace App\Http\Requests;

use App\Enums\UserRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class StoreUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', App\Models\User::class);
    }

    protected function prepareForValidation(): void
    {
        $role = strtolower($this->input('role'));

        // Superadmins and IT admins never belong to a directorate; force
        // null so a submitted value cannot survive. 'admin' may belong to
        // exactly one directorate, so preserve an explicitly submitted
        // directorate_id instead of zeroing it out.
        if (in_array($role, ['superadmin', 'it-admin'], true)) {
            $this->merge(['directorate_id' => null]);
        }
    }

    public function messages(): array
    {
        return [
            'directorate_id.required_unless' => 'Choose the directorate they work in.',
            'role.in' => 'The selected role is invalid.',
        ];
    }

    public function rules(): array
    {
        $allowedRoles = array_values(array_filter(
            array_map(static fn (UserRole $role) => $role->value, UserRole::cases()),
            static fn (string $role) => UserRole::from($role)->canBeRequestedByFrontOffice(),
        ));

        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'staff_id' => ['nullable', 'string', 'max:50', 'unique:users,staff_id'],
            'password' => ['required', 'string', Password::defaults()],
            'role' => ['required', 'string', Rule::in($allowedRoles)],
            'directorate_id' => ['required_unless:role,superadmin,it-admin', 'nullable', 'exists:directorates,id'],
            'status' => ['sometimes', 'in:active,inactive'],
        ];
    }
}
