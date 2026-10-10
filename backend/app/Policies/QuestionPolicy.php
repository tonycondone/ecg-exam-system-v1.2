<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\Question;
use App\Models\User;
use App\Services\AuditLogService;

/**
 * Approve/reject are restricted to `superadmin` and additionally scoped so
 * a superadmin may only decide on questions belonging to their own
 * directorate (cross-directorate review is out of scope for this system).
 */
class QuestionPolicy
{
    /**
     * Register a failed authorization for later audit logging.
     */
    private static function auditFailed(User $user, string $action, Question $question): void
    {
        AuditLogService::logFailedAuthorization($user, $action, $question);
    }

    public function viewAny(User $user): bool
    {
        return in_array($user->role, [UserRole::Admin, UserRole::Superadmin, UserRole::ItAdmin], true);
    }

    public function view(User $user, Question $question): bool
    {
        if ($user->role === UserRole::ItAdmin) {
            return true;
        }

        // Staff only. Candidates take exams through the attempt endpoints and
        // must never fetch a question directly, because the payload carries
        // correct_answer/explanation. This used to compare directorate_id
        // alone, so a candidate in the same directorate could read the answer
        // key for every question in it.
        if (! in_array($user->role, [UserRole::Admin, UserRole::Superadmin], true)) {
            self::auditFailed($user, 'view', $question);

            return false;
        }

        if ($user->directorate_id !== $question->directorate_id) {
            self::auditFailed($user, 'view', $question);

            return false;
        }

        return true;
    }

    public function create(User $user): bool
    {
        return in_array($user->role, [UserRole::Admin, UserRole::Superadmin], true);
    }

    public function update(User $user, Question $question): bool
    {
        if (! in_array($user->role, [UserRole::Admin, UserRole::Superadmin], true)) {
            return false;
        }

        return $question->created_by === $user->id || $user->role === UserRole::Superadmin;
    }

    public function delete(User $user, Question $question): bool
    {
        $allowed = $user->role === UserRole::Superadmin
            || ($user->role === UserRole::Admin && $question->created_by === $user->id);

        if (! $allowed) {
            self::auditFailed($user, 'delete', $question);
        }

        return $allowed;
    }

    public function submit(User $user, Question $question): bool
    {
        return in_array($user->role, [UserRole::Admin, UserRole::Superadmin], true)
            && $question->created_by === $user->id;
    }

    public function approve(User $user, Question $question): bool
    {
        $allowed = $user->role === UserRole::Superadmin
            && $user->directorate_id === $question->directorate_id;

        if (! $allowed) {
            self::auditFailed($user, 'approve', $question);
        }

        return $allowed;
    }

    public function reject(User $user, Question $question): bool
    {
        $allowed = $user->role === UserRole::Superadmin
            && $user->directorate_id === $question->directorate_id;

        if (! $allowed) {
            self::auditFailed($user, 'reject', $question);
        }

        return $allowed;
    }

    /**
     * Archiving/restoring is the admin's pipeline control: like approval,
     * it is a content-governing decision. it-admin is organisation-wide,
     * superadmin/admin are scoped to their own directorate; candidates
     * never get here (they are already excluded from viewAny/view).
     */
    public function archive(User $user, Question $question): bool
    {
        if ($user->role === UserRole::ItAdmin) {
            return true;
        }

        return in_array($user->role, [UserRole::Admin, UserRole::Superadmin], true)
            && $user->directorate_id === $question->directorate_id;
    }
}
