<?php

namespace App\Enums;

/**
 * Application RBAC role for `users.role`. Not to be confused with the
 * `job_roles` table (job roles / designations within a directorate).
 *
 * Roles, in descending privilege order:
 *
 * 1. Superadmin (IT) - accounts and organisation structure; never sees
 *    question content and belongs to no directorate.
 * 2. Exam Moderator - reviews (approves/rejects), archives and writes
 *    questions for their one directorate, and draws random question sets.
 * 3. Examiner - writes questions for their one directorate and sees only
 *    the questions they wrote.
 * 3b. Invigilator - runs quizzes in the exam lab, in every directorate:
 *    extra time, new access codes, reopening, closing later, results. No
 *    question content and no quiz set-up; belongs to no directorate.
 * 4. Candidate - legacy value kept for reference only; no account can be
 *    created as or changed into a candidate (quiz candidates are not users).
 *
 * Stored values before migration 000035 were it-admin, superadmin and admin.
 */
enum UserRole: string
{
    case Superadmin = 'superadmin';
    case Moderator = 'moderator';
    case Examiner = 'examiner';
    case Invigilator = 'invigilator';
    case Candidate = 'candidate';

    public function label(): string
    {
        return match ($this) {
            self::Superadmin => 'Superadmin (IT)',
            self::Moderator => 'Exam Moderator',
            self::Examiner => 'Examiner',
            self::Invigilator => 'Invigilator',
            self::Candidate => 'Candidate',
        };
    }

    /**
     * Roles a Superadmin (IT) can create or assign in the user console: every
     * role except Candidate (quiz candidates are not accounts). The very first
     * Superadmin on a new server comes from `php artisan user:create-superadmin`.
     */
    public function canBeAssignedInConsole(): bool
    {
        return $this !== self::Candidate;
    }

    /**
     * @return list<string> values for validation rules
     */
    public static function assignableInConsole(): array
    {
        return array_values(array_map(
            fn (self $role) => $role->value,
            array_filter(self::cases(), fn (self $role) => $role->canBeAssignedInConsole()),
        ));
    }

    /**
     * Superadmins (IT) and invigilators never belong to a directorate;
     * examiners and moderators each work in exactly one.
     */
    public function needsDirectorate(): bool
    {
        return $this === self::Examiner || $this === self::Moderator;
    }
}
