<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Shared policy for the organisational taxonomy models (job roles and the
 * subjects under them).
 *
 * These controllers previously ran with `auth:sanctum` only - no authorize()
 * call at all - so any authenticated account could
 * create, edit and delete curriculum structure. Read access stays open to
 * every authenticated user (mirroring DirectoratePolicy), while mutation is
 * limited to the roles the README grants for organisational structure.
 *
 * @phpstan-type Entity is any of Subject|JobRole
 */
class TaxonomyPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Model $entity): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return $user->role === UserRole::Superadmin || $user->role === UserRole::Moderator;
    }

    public function update(User $user, Model $entity): bool
    {
        return $user->role === UserRole::Superadmin || $user->role === UserRole::Moderator;
    }

    public function delete(User $user): bool
    {
        return $user->role === UserRole::Superadmin;
    }
}
