<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Directorate;
use App\Models\JobRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * IT admin console: dashboard figures, activity log, sign-in history,
 * organisation overview and the user list's status filter / counts.
 */
class AdminConsoleTest extends TestCase
{
    use RefreshDatabase;

    private function superadmin(): User
    {
        $admin = User::factory()->superadmin()->create(['name' => 'Ivy Admin']);
        $admin->forceFill(['two_factor_secret' => 'JBSWY3DPEHPK3PXP', 'two_factor_confirmed_at' => now()])->save();

        return $admin;
    }

    private function log(?User $actor, string $action, string $entityType, ?int $entityId, array $values = [], $at = null): void
    {
        $row = AuditLog::create([
            'user_id' => $actor?->id,
            'action' => $action,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'new_values' => $values ?: null,
            'ip_address' => '10.0.0.5',
        ]);
        if ($at) {
            $row->forceFill(['created_at' => $at])->save();
        }
    }

    public function test_only_it_admins_can_open_the_console(): void
    {
        foreach ([UserRole::Moderator, UserRole::Examiner] as $role) {
            $user = User::factory()->create(['role' => $role]);
            foreach (['dashboard', 'activity', 'sign-ins', 'organisation'] as $endpoint) {
                $this->actingAs($user)->getJson("/api/v1/admin/{$endpoint}")->assertStatus(403);
            }
        }
    }

    public function test_dashboard_reports_accounts_and_sign_ins(): void
    {
        $admin = $this->superadmin();
        $ready = User::factory()->create();
        $ready->forceFill(['two_factor_secret' => 'JBSWY3DPEHPK3PXP', 'two_factor_confirmed_at' => now()])->save();
        $newStarter = User::factory()->create();
        $newStarter->forceFill(['must_change_password' => true])->save();
        $locked = User::factory()->create();
        $locked->forceFill(['locked_at' => now(), 'two_factor_secret' => 'JBSWY3DPEHPK3PXP', 'two_factor_confirmed_at' => now()])->save();
        User::factory()->create(['status' => 'inactive']);

        // Today: two people signed in (one twice), one wrong code. Yesterday: one.
        $this->log($ready, 'auth.login', 'user', $ready->id);
        $this->log($ready, 'auth.login', 'user', $ready->id);
        $this->log($admin, 'auth.login', 'user', $admin->id);
        $this->log($locked, 'auth.login.failed', 'auth', null, ['reason' => 'invalid_two_factor_code']);
        $this->log($ready, 'auth.login', 'user', $ready->id, [], now()->subDay());

        $data = $this->actingAs($admin)->getJson('/api/v1/admin/dashboard')->assertOk()->json('data');

        $this->assertSame(['total' => 4, 'active' => 2, 'pending' => 1, 'locked' => 1], $data['totals']);
        $this->assertSame(2, $data['sign_ins']['signed_in']);
        $this->assertSame(1, $data['sign_ins']['change_from_yesterday']);
        $this->assertCount(7, $data['series']);
        $today = collect($data['series'])->firstWhere('date', today()->toDateString());
        $this->assertSame(['date' => today()->toDateString(), 'sign_ins' => 2, 'failed' => 1], $today);
        $this->assertSame(['finished' => 3, 'in_progress' => 0, 'not_started' => 1], $data['setup']);
        $this->assertSame([$locked->id], $data['locked_users']);
    }

    public function test_dashboard_range_can_be_changed(): void
    {
        $admin = $this->superadmin();

        $this->actingAs($admin)->getJson('/api/v1/admin/dashboard?days=30')->assertJsonCount(30, 'data.series');
        // Anything else falls back to 7 days.
        $this->actingAs($admin)->getJson('/api/v1/admin/dashboard?days=5')->assertJsonCount(7, 'data.series');
    }

    public function test_activity_log_describes_account_events_but_not_sign_ins(): void
    {
        $admin = $this->superadmin();
        $ama = User::factory()->create(['name' => 'Ama Mensah']);
        $this->log($admin, 'user.created', 'user', $ama->id);
        $this->log($admin, 'user.password_reset', 'user', $ama->id);
        $this->log($ama, 'auth.login', 'user', $ama->id);
        $this->log($admin, 'question.created', 'question', 1);

        $rows = $this->actingAs($admin)->getJson('/api/v1/admin/activity')->assertOk()->json('data');

        $this->assertSame(['Temporary password issued', 'Account created'], array_column($rows, 'description'));
        $this->assertSame('Ama Mensah', $rows[0]['subject']['name']);
        $this->assertSame('Ivy Admin', $rows[0]['actor']['name']);

        $this->actingAs($admin)->getJson('/api/v1/admin/activity?search=nobody')->assertJsonCount(0, 'data');
        $this->actingAs($admin)->getJson('/api/v1/admin/activity?search=Ama')->assertJsonCount(2, 'data');
    }

    public function test_sign_in_history_lists_successes_and_failures(): void
    {
        $admin = $this->superadmin();
        $kofi = User::factory()->create(['name' => 'Kofi Boateng']);
        $this->log($kofi, 'auth.login.failed', 'auth', null, ['email' => $kofi->email, 'reason' => 'invalid_two_factor_code']);
        $this->log($kofi, 'auth.login', 'user', $kofi->id);
        $this->log(null, 'auth.login.failed', 'auth', null, ['email' => 'unknown@ecg.test', 'reason' => 'invalid_credentials']);

        $rows = $this->actingAs($admin)->getJson('/api/v1/admin/sign-ins')->assertOk()->json('data');

        $this->assertSame(['Wrong password', 'Signed in', 'Wrong code'], array_column($rows, 'result'));
        $this->assertNull($rows[0]['user']);
        $this->assertSame('unknown@ecg.test', $rows[0]['email']);
        $this->assertSame('Kofi Boateng', $rows[1]['user']['name']);

        $this->actingAs($admin)->getJson('/api/v1/admin/sign-ins?result=failed')->assertJsonCount(2, 'data');
    }

    public function test_organisation_overview_counts_people_and_lists_job_roles(): void
    {
        $admin = $this->superadmin();
        $grid = Directorate::factory()->create(['name' => 'Grid Operations', 'description' => 'Runs the grid']);
        User::factory()->create(['role' => UserRole::Moderator, 'directorate_id' => $grid->id, 'name' => 'Ama Owusu']);
        User::factory()->create(['role' => UserRole::Examiner, 'directorate_id' => $grid->id]);
        $lineman = JobRole::factory()->create(['directorate_id' => $grid->id, 'name' => 'Lineman']);
        \App\Models\Question::factory()->count(2)->create([
            'directorate_id' => $grid->id,
            'job_role_id' => $lineman->id,
            'subject_id' => \App\Models\Subject::factory()->create(['job_role_id' => $lineman->id])->id,
        ]);

        $row = collect($this->actingAs($admin)->getJson('/api/v1/admin/organisation')->assertOk()->json('data'))
            ->firstWhere('name', 'Grid Operations');

        $this->assertSame(2, $row['users_count']);
        $this->assertSame(1, $row['moderators_count']);
        $this->assertSame('Runs the grid', $row['description']);
        $this->assertSame(['Ama Owusu'], array_column($row['moderators'], 'name'));
        $this->assertSame(['Lineman'], array_column($row['job_roles'], 'name'));
        // A count only: IT admins never receive question content.
        $this->assertSame(2, $row['job_roles'][0]['questions_count']);
        $this->assertStringNotContainsString('question_text', json_encode($row));
    }

    public function test_user_list_filters_by_status_and_reports_counts_and_last_login(): void
    {
        $admin = $this->superadmin();
        $locked = User::factory()->create(['name' => 'Locked Person']);
        $locked->forceFill(['locked_at' => now()])->save();
        User::factory()->create(['name' => 'Gone Person', 'status' => 'inactive']);
        $this->log($admin, 'auth.login', 'user', $admin->id);

        $response = $this->actingAs($admin)->getJson('/api/v1/users?status=locked')->assertOk();
        $this->assertSame(['Locked Person'], array_column($response->json('data'), 'name'));
        $this->assertSame('locked', $response->json('data.0.account_status'));

        $all = $this->actingAs($admin)->getJson('/api/v1/users')->json();
        $this->assertSame(1, $all['counts']['superadmin']);
        $this->assertSame(2, $all['counts']['examiner']);
        $me = collect($all['data'])->firstWhere('id', $admin->id);
        $this->assertNotNull($me['last_login_at']);
        $this->assertSame('active', $me['account_status']);
    }
}
