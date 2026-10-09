<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\GeneratedSet;
use App\Models\User;

/**
 * A generated set is an exam-paper building block: its payload includes the
 * full question content, so access is restricted to staff roles (candidates
 * must never reach it) and scoped to the reviewer's directorate, mirroring
 * QuestionPolicy/ExamBlueprintPolicy.
 */
class GeneratedSetPolicy
{
    public function viewAny(User $user): bool
    {
        return in_array($user->role, [UserRole::Admin, UserRole::Superadmin, UserRole::ItAdmin], true);
    }

    public function view(User $user, GeneratedSet $set): bool
    {
        if ($user->role === UserRole::ItAdmin) {
            return true;
        }

        return in_array($user->role, [UserRole::Admin, UserRole::Superadmin], true)
            && $user->directorate_id === $set->directorate_id;
    }

    public function create(User $user): bool
    {
        return in_array($user->role, [UserRole::Admin, UserRole::Superadmin], true);
    }
}
