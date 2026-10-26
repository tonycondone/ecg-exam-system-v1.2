<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\Quiz;
use App\Models\User;

/**
 * Quizzes are run by exam moderators, for their own directorate only, like
 * the question sets they are built from. Examiners and Superadmins (IT) never
 * see them.
 */
class QuizPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->role === UserRole::Moderator && $user->directorate_id !== null;
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function view(User $user, Quiz $quiz): bool
    {
        return $this->viewAny($user) && (int) $user->directorate_id === (int) $quiz->directorate_id;
    }

    public function update(User $user, Quiz $quiz): bool
    {
        return $this->view($user, $quiz);
    }

    public function delete(User $user, Quiz $quiz): bool
    {
        return $this->view($user, $quiz);
    }
}
