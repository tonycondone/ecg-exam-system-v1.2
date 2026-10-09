<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\Exam;
use App\Models\User;

class ExamPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Exam $exam): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return in_array($user->role, [UserRole::Admin, UserRole::Superadmin], true);
    }

    public function update(User $user, Exam $exam): bool
    {
        return in_array($user->role, [UserRole::Admin, UserRole::Superadmin], true);
    }

    public function publish(User $user, Exam $exam): bool
    {
        return in_array($user->role, [UserRole::Admin, UserRole::Superadmin], true);
    }

    public function delete(User $user, Exam $exam): bool
    {
        return $user->role === UserRole::Superadmin;
    }

    public function viewResults(User $user, Exam $exam): bool
    {
        return in_array($user->role, [UserRole::Admin, UserRole::Superadmin, UserRole::ItAdmin], true);
    }
}
