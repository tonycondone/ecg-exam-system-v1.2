<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Candidate;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\QuizInvitation;
use App\Models\QuizInvitationNote;
use App\Models\User;
use App\Services\PersonalDataPruner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * The retention side of PRIVACY.md: old audit rows and failed jobs are
 * deleted, while candidates and deleted staff are anonymised without losing
 * the results that reference them.
 */
class PrivacyRetentionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Each test turns on only the category it is about.
        config([
            'privacy.candidate_retention_days' => 0,
            'privacy.audit_log_retention_days' => 0,
            'privacy.deleted_user_retention_days' => 0,
            'privacy.failed_job_retention_days' => 0,
        ]);
    }

    public function test_old_audit_logs_and_failed_jobs_are_deleted(): void
    {
        $oldLog = AuditLog::create([
            'user_id' => null,
            'action' => 'test.old',
            'entity_type' => 'test',
        ]);
        DB::table('audit_logs')->where('id', $oldLog->id)->update(['created_at' => now()->subDays(40)]);
        $recentLog = AuditLog::create([
            'user_id' => null,
            'action' => 'test.recent',
            'entity_type' => 'test',
        ]);

        DB::table('failed_jobs')->insert([
            'uuid' => (string) Str::uuid(),
            'connection' => 'database',
            'queue' => 'default',
            'payload' => '{}',
            'exception' => 'old failure',
            'failed_at' => now()->subDays(40),
        ]);
        DB::table('failed_jobs')->insert([
            'uuid' => (string) Str::uuid(),
            'connection' => 'database',
            'queue' => 'default',
            'payload' => '{}',
            'exception' => 'recent failure',
            'failed_at' => now(),
        ]);

        config([
            'privacy.audit_log_retention_days' => 30,
            'privacy.failed_job_retention_days' => 30,
        ]);

        $result = (new PersonalDataPruner)->prune();

        $this->assertSame(1, $result['audit_logs']);
        $this->assertSame(1, $result['failed_jobs']);
        $this->assertDatabaseMissing('audit_logs', ['id' => $oldLog->id]);
        $this->assertDatabaseHas('audit_logs', ['id' => $recentLog->id]);
        $this->assertDatabaseHas('failed_jobs', ['exception' => 'recent failure']);
        $this->assertDatabaseMissing('failed_jobs', ['exception' => 'old failure']);
    }

    public function test_a_candidate_from_a_closed_quiz_is_anonymised_but_the_result_stays(): void
    {
        $oldQuiz = Quiz::factory()->create([
            'opens_at' => now()->subDays(90),
            'closes_at' => now()->subDays(60),
        ]);
        $moderator = User::factory()->moderator()->create(['directorate_id' => $oldQuiz->directorate_id]);
        $candidate = Candidate::factory()->create([
            'name' => 'Ama Mensah',
            'email' => 'ama@example.com',
            'phone' => '0241234567',
            'staff_id' => 'ECG-42',
        ]);
        $invitation = QuizInvitation::forceCreate([
            'quiz_id' => $oldQuiz->id,
            'candidate_id' => $candidate->id,
            'access_code_hash' => Hash::make('K7PM-Q2XD'),
            'email_status' => QuizInvitation::EMAIL_FAILED,
            'email_error' => '550 ama@example.com refused',
            'imported_by' => $moderator->id,
            'session_token_hash' => hash('sha256', 'old-token'),
        ]);
        QuizInvitationNote::create([
            'quiz_invitation_id' => $invitation->id,
            'user_id' => $moderator->id,
            'body' => 'PC froze; moved Ama to PC 12.',
        ]);
        $attempt = QuizAttempt::forceCreate([
            'quiz_invitation_id' => $invitation->id,
            'started_at' => now()->subDays(61),
            'deadline_at' => now()->subDays(61)->addHour(),
            'submitted_at' => now()->subDays(61)->addMinutes(45),
            'score' => 8,
            'max_score' => 10,
            'percent' => 80,
            'passed' => true,
        ]);

        // A different person on a quiz that closed a week ago is untouched.
        $recentQuiz = Quiz::factory()->create([
            'opens_at' => now()->subDays(10),
            'closes_at' => now()->subDays(5),
        ]);
        $recentCandidate = Candidate::factory()->create([
            'name' => 'Kofi Boateng',
            'email' => 'kofi@example.com',
        ]);
        QuizInvitation::forceCreate([
            'quiz_id' => $recentQuiz->id,
            'candidate_id' => $recentCandidate->id,
            'imported_by' => $moderator->id,
        ]);

        config(['privacy.candidate_retention_days' => 30]);
        $result = (new PersonalDataPruner)->prune();

        $this->assertSame(1, $result['candidates']);

        $candidate->refresh();
        $this->assertSame('Removed candidate', $candidate->name);
        $this->assertSame("removed-candidate-{$candidate->id}@privacy.invalid", $candidate->email);
        $this->assertNull($candidate->phone);
        $this->assertNull($candidate->staff_id);

        $invitation->refresh();
        $this->assertNull($invitation->access_code_hash);
        $this->assertNull($invitation->session_token_hash);
        $this->assertNull($invitation->email_error);
        $this->assertDatabaseMissing('quiz_invitation_notes', ['quiz_invitation_id' => $invitation->id]);

        // The anonymous result is still there for reporting.
        $this->assertModelExists($attempt);
        $this->assertSame(80.0, (float) $attempt->fresh()->percent);

        $recentCandidate->refresh();
        $this->assertSame('Kofi Boateng', $recentCandidate->name);
        $this->assertSame('kofi@example.com', $recentCandidate->email);

        // A second run must not count or rewrite the already-anonymised row.
        $this->assertSame(0, (new PersonalDataPruner)->prune()['candidates']);
    }

    public function test_a_deleted_staff_account_is_anonymised_after_the_retention_period(): void
    {
        $user = User::factory()->create([
            'name' => 'Gone Person',
            'email' => 'gone@example.com',
            'staff_id' => 'ECG-999',
        ]);
        $user->forceFill([
            'two_factor_secret' => 'secret',
            'two_factor_confirmed_at' => now(),
        ])->save();
        $user->createToken('old-device');
        $this->assertDatabaseHas('personal_access_tokens', ['tokenable_id' => $user->id]);
        $user->delete();
        DB::table('users')->where('id', $user->id)->update(['deleted_at' => now()->subDays(100)]);

        config(['privacy.deleted_user_retention_days' => 90]);
        $result = (new PersonalDataPruner)->prune();

        $this->assertSame(1, $result['deleted_users']);

        $user = User::withTrashed()->findOrFail($user->id);
        $this->assertSame('Deleted user', $user->name);
        $this->assertSame("deleted-user-{$user->id}@privacy.invalid", $user->email);
        $this->assertNull($user->staff_id);
        $this->assertNull($user->two_factor_secret);
        $this->assertSame('inactive', $user->status);
        $this->assertFalse(Hash::check('password', $user->password));
        $this->assertNotNull($user->deleted_at);
        $this->assertDatabaseMissing('personal_access_tokens', ['tokenable_id' => $user->id]);
    }
}
