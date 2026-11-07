<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\Quiz;
use App\Models\User;

/**
 * Two jobs, two roles:
 *
 *   Exam moderators set quizzes up, for their own directorate only, like the
 *   question sets they are built from: create, edit, delete, import
 *   candidates, send codes. They can follow the live view and the results.
 *
 *   Invigilators run quizzes in the exam lab, in every directorate: extra
 *   time, new access codes, reopening, closing later, resending a code email.
 *   They see the live view and the results, and export them.
 *
 * Examiners and Superadmins (IT) never see quizzes.
 */
class QuizPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->isModerator($user) || $user->role === UserRole::Invigilator;
    }

    /**
     * Details, live view, results and the results export.
     */
    public function view(User $user, Quiz $quiz): bool
    {
        return $this->ownModerator($user, $quiz) || $user->role === UserRole::Invigilator;
    }

    public function create(User $user): bool
    {
        return $this->isModerator($user);
    }

    /**
     * Setting the quiz up: edit, candidates, sending codes.
     */
    public function update(User $user, Quiz $quiz): bool
    {
        return $this->ownModerator($user, $quiz);
    }

    public function delete(User $user, Quiz $quiz): bool
    {
        return $this->ownModerator($user, $quiz);
    }

    /**
     * Running it in the lab: extra time, new codes, reopening, closing later.
     */
    public function invigilate(User $user, Quiz $quiz): bool
    {
        return $user->role === UserRole::Invigilator;
    }

    /**
     * Resending one code email: part of setting up, but also needed in the
     * lab when the moderator isn't around.
     */
    public function resendCode(User $user, Quiz $quiz): bool
    {
        return $this->update($user, $quiz) || $this->invigilate($user, $quiz);
    }

    private function isModerator(User $user): bool
    {
        return $user->role === UserRole::Moderator && $user->directorate_id !== null;
    }

    private function ownModerator(User $user, Quiz $quiz): bool
    {
        return $this->isModerator($user) && (int) $user->directorate_id === (int) $quiz->directorate_id;
    }
}
