<?php

namespace App\Policies;

use App\Enums\QuestionStatus;
use App\Enums\UserRole;
use App\Models\Question;
use App\Models\User;
use App\Services\AuditLogService;

/**
 * Who can do what with questions:
 *
 *  - IT admin:   nothing. IT admins manage accounts and never see a question.
 *  - Admin:      writes questions for any job role in their one directorate,
 *                and sees, edits and submits only the questions they wrote.
 *  - Superadmin: sees every question in their one directorate once it has
 *                been submitted, approves or rejects them, can write
 *                questions too, archives/restores, and draws random sets
 *                (GeneratedSetPolicy).
 *
 * A draft is private to its author, whoever they are: nobody else sees it
 * until it is submitted (QuestionController::scopeToUser lists the same).
 */
class QuestionPolicy
{
    /**
     * Whether the user may see (and so open or edit) the question. Shared by
     * view/update and anything that must not reveal a hidden question, such
     * as the duplicate message. Never writes an audit entry.
     */
    public static function canSee(User $user, Question $question): bool
    {
        return match ($user->role) {
            UserRole::Examiner => self::isAuthor($user, $question),
            UserRole::Moderator => self::inDirectorate($user, $question)
                && ($question->status !== QuestionStatus::Draft || self::isAuthor($user, $question)),
            default => false,
        };
    }

    private static function auditFailed(User $user, string $action, Question $question): void
    {
        AuditLogService::logFailedAuthorization($user, $action, $question);
    }

    private static function isAuthor(User $user, Question $question): bool
    {
        return (int) $question->created_by === (int) $user->id;
    }

    private static function inDirectorate(User $user, Question $question): bool
    {
        return $user->directorate_id !== null
            && (int) $user->directorate_id === (int) $question->directorate_id;
    }

    /**
     * Admins and superadmins with a directorate can work with questions at all.
     */
    public function viewAny(User $user): bool
    {
        return in_array($user->role, [UserRole::Examiner, UserRole::Moderator], true)
            && $user->directorate_id !== null;
    }

    public function view(User $user, Question $question): bool
    {
        $allowed = self::canSee($user, $question);

        if (! $allowed) {
            self::auditFailed($user, 'view', $question);
        }

        return $allowed;
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    /**
     * Authors edit their own questions; a superadmin may also edit any
     * submitted question in their directorate (never someone else's draft).
     */
    public function update(User $user, Question $question): bool
    {
        return self::canSee($user, $question);
    }

    public function delete(User $user, Question $question): bool
    {
        $allowed = $this->update($user, $question);

        if (! $allowed) {
            self::auditFailed($user, 'delete', $question);
        }

        return $allowed;
    }

    /**
     * Only the author sends their own question for review.
     */
    public function submit(User $user, Question $question): bool
    {
        return in_array($user->role, [UserRole::Examiner, UserRole::Moderator], true)
            && self::isAuthor($user, $question);
    }

    public function approve(User $user, Question $question): bool
    {
        $allowed = $user->role === UserRole::Moderator && self::inDirectorate($user, $question);

        if (! $allowed) {
            self::auditFailed($user, 'approve', $question);
        }

        return $allowed;
    }

    public function reject(User $user, Question $question): bool
    {
        return $this->approve($user, $question);
    }

    /**
     * Taking questions in and out of the bank is a superadmin decision.
     */
    public function archive(User $user, Question $question): bool
    {
        return $user->role === UserRole::Moderator && self::inDirectorate($user, $question);
    }
}
