<?php

namespace App\Enums;

/**
 * Application RBAC role for `users.role`. Not to be confused with the
 * `job_roles` table (job roles / designations within a directorate).
 *
 *  - IT admin:   accounts and organisation structure; never sees questions.
 *  - Admin:      writes questions for their one directorate.
 *  - Superadmin: reviews and writes questions for their one directorate and
 *                draws random question sets.
 */
enum UserRole: string
{
    case ItAdmin = 'it-admin';
    case Admin = 'admin';
    case Superadmin = 'superadmin';

    public function label(): string
    {
        return match ($this) {
            self::ItAdmin => 'IT Admin',
            self::Admin => 'Admin',
            self::Superadmin => 'Super Admin',
        };
    }

    /**
     * IT admins never belong to a directorate; the other roles must.
     */
    public function needsDirectorate(): bool
    {
        return $this !== self::ItAdmin;
    }
}
