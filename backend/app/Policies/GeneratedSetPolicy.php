<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\GeneratedSet;
use App\Models\User;

/**
 * Drawing random question sets from the bank is a superadmin power, scoped
 * to their own directorate. A set carries the full questions and answer
 * key, so nobody else can see one.
 */
class GeneratedSetPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->role === UserRole::Superadmin;
    }

    public function view(User $user, GeneratedSet $set): bool
    {
        return $user->role === UserRole::Superadmin
            && $user->directorate_id !== null
            && (int) $user->directorate_id === (int) $set->directorate_id;
    }

    public function create(User $user): bool
    {
        return $user->role === UserRole::Superadmin && $user->directorate_id !== null;
    }
}
