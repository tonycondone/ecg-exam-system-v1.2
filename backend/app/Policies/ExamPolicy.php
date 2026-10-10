<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\Exam;
use App\Models\User;

class ExamPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Exam $exam): bool
    {
        // Candidates must not read exam details (question composition, marks)
        // directly; they interact through the attempt endpoints, which enforce
        // cohort visibility themselves. Letting view() return true here would
        // have let any candidate fetch any exam, including one assigned to a
        // cohort they are not in, via GET /exams/{id}.
        if ($user->isCandidate()) {
            return false;
        }

        return true;
    }

    /**
     * README RBAC: "Manage exams" is granted to it-admin (organisation wide)
     * and to admin/superadmin. it-admin was previously omitted here, which
     * contradicted the docs, the route guards in the SPA and the fact that
     * ExamBlueprintPolicy::generate already admits it-admin.
     */
    public function create(User $user): bool
    {
        return in_array($user->role, [UserRole::Admin, UserRole::Superadmin, UserRole::ItAdmin], true);
    }

    public function update(User $user, Exam $exam): bool
    {
        return in_array($user->role, [UserRole::Admin, UserRole::Superadmin, UserRole::ItAdmin], true);
    }

    public function publish(User $user, Exam $exam): bool
    {
        return in_array($user->role, [UserRole::Admin, UserRole::Superadmin, UserRole::ItAdmin], true);
    }

    public function delete(User $user, Exam $exam): bool
    {
        return $user->role === UserRole::Superadmin;
    }

    public function viewResults(User $user, Exam $exam): bool
    {
        return in_array($user->role, [UserRole::Admin, UserRole::Superadmin, UserRole::ItAdmin], true);
    }
}
