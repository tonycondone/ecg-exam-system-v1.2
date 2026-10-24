<?php

namespace App\Enums;

use RuntimeException;

/**
 * Application RBAC role for `users.role`. Not to be confused with the
 * `job_roles` table (job roles / designations within a directorate).
 *
 * Roles are listed in descending privilege order.
 *     *  - Superadmin: accounts and organisation structure; never sees questions.
 *  - Admin:      IT administration: accounts, sessions, and the admin console;
 *                never writes questions and has no directorate.
 *  - Examiner:   writes questions for their one directorate.
 *  - Moderator:  reviews and writes questions for their one directorate and
 *                draws random question sets.
 *  - Candidate:  inactive legacy role preserved from the removed exam/candidate
 *                tables; users may not be created or changed into it.
 */
enum UserRole: string
{
    case Superadmin = 'superadmin';
    case Admin = 'admin';
    case ItAdmin = 'it-admin';
    case Examiner = 'examiner';
    case Moderator = 'moderator';
    case Candidate = 'candidate';

    public function createIfNonSuperadmin(): static
    {
        if ($this === self::Superadmin) {
            throw new RuntimeException('Only non superadmin roles can be created through the front office.');
        }

        return $this;
    }

    /**
     * Allowed in StoreUserRequest / front-office sign-up. Superadmin and IT
     * admin are privileged roles created only through the admin console.
     */
    public function canBeRequestedByFrontOffice(): bool
    {
        return $this !== self::Superadmin && $this !== self::ItAdmin;
    }

    public function label(): string
    {
        return match ($this) {
            self::Superadmin => 'Superadmin',
            self::Admin => 'Admin',
            self::ItAdmin => 'It admin',
            self::Examiner => 'Examiner',
            self::Moderator => 'Moderator',
            self::Candidate => 'Candidate',
        };
    }

    /**
     * Superadmins (the accounts/structure role) and admins (the IT admins who
     * manage accounts, sessions, and the console) never belong to a directorate;
     * the other roles must.
     */
    public function needsDirectorate(): bool
    {
        return $this !== self::Superadmin && $this !== self::Admin && $this !== self::ItAdmin;
    }
}
