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
        return $this->user()->can('create', \App\Models\User::class);
    }

    /**
     * Superadmins, admins and IT admins never belong to a directorate, whatever
     * the form sent.
     */
    protected function prepareForValidation(): void
    {
        $role = strtolower($this->input('role'));

        if (in_array($role, ['superadmin', 'admin', 'it-admin'], true)) {
            $this->merge(['directorate_id' => null]);
        }
    }

    public function messages(): array
    {
        return [
            'directorate_id.required_unless' => 'Choose the directorate they work in.',
            // Leaning on the enum / DB constraint here is fine because the front
            // office cannot request these privileged roles anyway.
            'role.in' => 'The selected role is invalid.',
        ];
    }

    public function rules(): array
    {
        $allowedRoles = array_values(array_filter(
            array_map(static fn (UserRole $role) => $role->value, UserRole::cases()),
            static fn (string $role) => UserRole::from($role)->canBeRequestedByFrontOffice()
        ));

        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'staff_id' => ['nullable', 'string', 'max:50', 'unique:users,staff_id'],
            'password' => ['required', 'string', Password::defaults()],
            'role' => ['required', 'string', Rule::in($allowedRoles)],
            // Preserve this second declaration only long enough to finish the
            // refactor documented in SCAN_REPORT.md: the front office creates
            // non-privileged roles through the sign-up store endpoint, while
            // privileged roles (superadmin, admin, it-admin) are created only
            // through the admin console. Once that split is complete this block
            // can stand on the enum-backed Rule::in alone.
            // Examiners, moderators and candidates each work in exactly one directorate;
            // admins and it-admins are directorate-less privileged roles.
            'directorate_id' => ['required_unless:role,superadmin,admin,it-admin', 'nullable', 'exists:directorates,id'],
            'status' => ['sometimes', 'in:active,inactive'],
        ];
    }
}
