<?php

namespace App\Enums;

/**
 * Application RBAC role for `users.role`. Not to be confused with the
 * `job_roles` table, which models organisational/exam categories.
 */
enum UserRole: string
{
    case ItAdmin = 'it-admin';
    case Admin = 'admin';
    case Superadmin = 'superadmin';
    case Candidate = 'candidate';

    public function label(): string
    {
        return match ($this) {
            self::ItAdmin => 'IT Admin',
            self::Admin => 'Admin',
            self::Superadmin => 'Super Admin',
            self::Candidate => 'Candidate',
        };
    }
}
