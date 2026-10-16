<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\User;

/**
 * User management (create/update/delete other users) is restricted to
 * it-admin, matching the spec requirement that only IT administrators
 * manage system accounts.
 */
class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->role === UserRole::ItAdmin || $user->role === UserRole::Superadmin || $user->role === UserRole::Admin;
    }

    public function view(User $user, User $model): bool
    {
        return $user->id === $model->id || $user->role === UserRole::ItAdmin;
    }

    public function create(User $user): bool
    {
        return $user->role === UserRole::ItAdmin;
    }

    public function update(User $user, User $model): bool
    {
        return $user->role === UserRole::ItAdmin || $user->id === $model->id;
    }

    /**
     * Clearing a login lockout is account management, so it is it-admin
     * only (users can never unlock themselves).
     */
    public function unlock(User $user, User $model): bool
    {
        return $user->role === UserRole::ItAdmin;
    }

    /**
     * Only it-admins issue temporary passwords (password recovery).
     */
    public function resetPassword(User $user, User $model): bool
    {
        return $user->role === UserRole::ItAdmin;
    }

    /**
     * Only it-admins can reset a user's authenticator (lost phone).
     */
    public function resetTwoFactor(User $user, User $model): bool
    {
        return $user->role === UserRole::ItAdmin;
    }

    public function delete(User $user, User $model): bool
    {
        return $user->role === UserRole::ItAdmin && $user->id !== $model->id;
    }
}
