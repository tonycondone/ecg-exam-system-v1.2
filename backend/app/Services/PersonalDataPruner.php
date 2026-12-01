<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Candidate;
use App\Models\QuizInvitation;
use App\Models\QuizInvitationNote;
use App\Models\User;
use App\Models\WebauthnCredential;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Applies the retention periods in config/privacy.php.
 *
 * Two kinds of action, because deleting rows is not always possible or wise:
 *
 *   delete    audit logs, invitation notes and failed jobs
 *   anonymise candidates and deleted staff, keeping the row and its results
 *             because quizzes, questions and audit entries reference it
 *
 * Candidate rows are anonymised only once every quiz they were invited to
 * closed before the cutoff. Answers and scores stay attached to the anonymous
 * row, so old result statistics still work without keeping the person's name.
 */
class PersonalDataPruner
{
    private const CHUNK_SIZE = 200;

    /**
     * @return array<string, int> rows deleted or anonymised, by category
     */
    public function prune(): array
    {
        return [
            'audit_logs' => $this->pruneAuditLogs(),
            'candidates' => $this->pruneCandidates(),
            'deleted_users' => $this->pruneDeletedUsers(),
            'failed_jobs' => $this->pruneFailedJobs(),
        ];
    }

    private function cutoff(string $configKey): ?Carbon
    {
        $days = max(0, (int) config("privacy.{$configKey}", 0));

        return $days > 0 ? now()->subDays($days) : null;
    }

    private function pruneAuditLogs(): int
    {
        $cutoff = $this->cutoff('audit_log_retention_days');

        return $cutoff === null ? 0 : AuditLog::where('created_at', '<', $cutoff)->delete();
    }

    private function pruneCandidates(): int
    {
        $cutoff = $this->cutoff('candidate_retention_days');
        if ($cutoff === null) {
            return 0;
        }

        $count = 0;

        Candidate::query()
            ->with('invitations:id,candidate_id')
            // Skip rows already anonymised so a later run does not count them
            // again (they still match the closed-quiz condition).
            ->where('email', 'not like', 'removed-candidate-%@privacy.invalid')
            ->where(function ($query) use ($cutoff) {
                // A person removed from every quiz has no close date to wait
                // for, so their own last update is the reference point.
                $query->where(function ($query) use ($cutoff) {
                    $query->whereDoesntHave('invitations')
                        ->where('updated_at', '<', $cutoff);
                })->orWhere(function ($query) use ($cutoff) {
                    // Everyone still attached to a quiz that has not yet been
                    // closed for long enough is left alone.
                    $query->whereHas('invitations')
                        ->whereDoesntHave('invitations.quiz', fn ($quiz) => $quiz->where('closes_at', '>=', $cutoff));
                });
            })
            ->orderBy('id')
            ->chunkById(self::CHUNK_SIZE, function ($candidates) use (&$count) {
                $invitationIds = $candidates
                    ->flatMap(fn (Candidate $candidate) => $candidate->invitations->modelKeys())
                    ->all();

                if ($invitationIds !== []) {
                    // Free-text notes can identify the person, and the code and
                    // session hashes plus the mail error are no longer needed.
                    QuizInvitationNote::whereIn('quiz_invitation_id', $invitationIds)->delete();

                    QuizInvitation::whereIn('id', $invitationIds)->update([
                        'access_code_hash' => null,
                        'session_token_hash' => null,
                        'email_error' => null,
                    ]);
                }

                foreach ($candidates as $candidate) {
                    $this->anonymiseCandidate($candidate);
                    $count++;
                }
            });

        return $count;
    }

    private function anonymiseCandidate(Candidate $candidate): void
    {
        // The row and its attempts/answers stay: only the identity goes.
        $candidate->forceFill([
            'name' => 'Removed candidate',
            'email' => "removed-candidate-{$candidate->getKey()}@privacy.invalid",
            'phone' => null,
            'staff_id' => null,
        ])->save();
    }

    private function pruneDeletedUsers(): int
    {
        $cutoff = $this->cutoff('deleted_user_retention_days');
        if ($cutoff === null) {
            return 0;
        }

        $count = 0;

        User::onlyTrashed()
            ->where('deleted_at', '<', $cutoff)
            // The marker email keeps a second run from counting the same row.
            ->where('email', 'not like', 'deleted-user-%@privacy.invalid')
            ->orderBy('id')
            ->chunkById(self::CHUNK_SIZE, function ($users) use (&$count) {
                $userIds = $users->modelKeys();

                WebauthnCredential::whereIn('user_id', $userIds)->delete();

                PersonalAccessToken::where('tokenable_type', (new User)->getMorphClass())
                    ->whereIn('tokenable_id', $userIds)
                    ->delete();

                foreach ($users as $user) {
                    $user->forceFill([
                        'name' => 'Deleted user',
                        'email' => "deleted-user-{$user->getKey()}@privacy.invalid",
                        'staff_id' => null,
                        'password' => Str::random(64),
                        'remember_token' => null,
                        'two_factor_secret' => null,
                        'two_factor_confirmed_at' => null,
                        'two_factor_last_used_step' => null,
                        'status' => 'inactive',
                    ])->saveQuietly();

                    $count++;
                }
            });

        return $count;
    }

    private function pruneFailedJobs(): int
    {
        $cutoff = $this->cutoff('failed_job_retention_days');

        return $cutoff === null
            ? 0
            : DB::table('failed_jobs')->where('failed_at', '<', $cutoff)->delete();
    }
}
