<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\ExamBlueprint;
use App\Models\User;

class ExamBlueprintPolicy
{
    public function viewAny(User $user): bool
    {
        return in_array($user->role, [UserRole::Admin, UserRole::Superadmin, UserRole::ItAdmin], true);
    }

    public function view(User $user, ExamBlueprint $blueprint): bool
    {
        if ($user->role === UserRole::ItAdmin) {
            return true;
        }

        return in_array($user->role, [UserRole::Admin, UserRole::Superadmin], true)
            && $user->directorate_id === $blueprint->directorate_id;
    }

    public function create(User $user): bool
    {
        return in_array($user->role, [UserRole::Admin, UserRole::Superadmin], true);
    }

    public function update(User $user, ExamBlueprint $blueprint): bool
    {
        return $user->role === UserRole::Superadmin
            && $user->directorate_id === $blueprint->directorate_id;
    }

    /**
     * Generating an exam from a blueprint is part of "manage exams /
     * blueprints", which the RBAC table grants to it-admin (organisation
     * wide) and to admin/superadmin within their own directorate. It used
     * to be superadmin-only, which contradicted the documented permissions,
     * the SPA (which exposes the generate action to admins and it-admins)
     * and the feature test for the insufficient-pool path.
     */
    public function generate(User $user, ExamBlueprint $blueprint): bool
    {
        if ($user->role === UserRole::ItAdmin) {
            return true;
        }

        return in_array($user->role, [UserRole::Admin, UserRole::Superadmin], true)
            && $user->directorate_id === $blueprint->directorate_id;
    }

    public function delete(User $user, ExamBlueprint $blueprint): bool
    {
        return $user->role === UserRole::Superadmin;
    }
}
