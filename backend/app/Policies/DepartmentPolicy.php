<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\Department;
use App\Models\User;

class DepartmentPolicy
{
    // Organisation structure is IT admin work, like directorates and job roles.
    private const ALLOWED_CREATE = [UserRole::Superadmin];

    private const ALLOWED_UPDATE = [UserRole::Superadmin];

    private const ALLOWED_DELETE = [UserRole::Superadmin];

    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Department $department): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return in_array($user->role, self::ALLOWED_CREATE, true);
    }

    public function update(User $user, Department $department): bool
    {
        return in_array($user->role, self::ALLOWED_UPDATE, true);
    }

    public function delete(User $user, Department $department): bool
    {
        return in_array($user->role, self::ALLOWED_DELETE, true);
    }
}
