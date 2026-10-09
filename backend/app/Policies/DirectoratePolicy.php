<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\Directorate;
use App\Models\User;

class DirectoratePolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Directorate $directorate): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return $user->role === UserRole::ItAdmin || $user->role === UserRole::Superadmin;
    }

    public function update(User $user, Directorate $directorate): bool
    {
        return $user->role === UserRole::ItAdmin || $user->role === UserRole::Superadmin;
    }

    public function delete(User $user, Directorate $directorate): bool
    {
        return $user->role === UserRole::ItAdmin;
    }
}
