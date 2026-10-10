<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\Cohort;
use App\Models\User;

class CohortPolicy
{
    public function viewAny(User $user): bool
    {
        return ! $user->isCandidate();
    }

    public function view(User $user, Cohort $cohort): bool
    {
        return ! $user->isCandidate();
    }

    public function create(User $user): bool
    {
        return in_array($user->role, [UserRole::Admin, UserRole::Superadmin, UserRole::ItAdmin], true);
    }

    public function update(User $user, Cohort $cohort): bool
    {
        return in_array($user->role, [UserRole::Admin, UserRole::Superadmin, UserRole::ItAdmin], true);
    }

    public function delete(User $user, Cohort $cohort): bool
    {
        return in_array($user->role, [UserRole::Superadmin, UserRole::ItAdmin], true);
    }
}
