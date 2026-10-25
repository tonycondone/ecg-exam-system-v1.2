<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Per-account lockout: LOGIN_MAX_ATTEMPTS (3) consecutive failed logins lock
 * the account regardless of which IP they came from and regardless of how
 * much time passes between them. Only an it-admin (or `user:unlock`) can lift
 * the lock.
 */
class AccountLockoutTest extends TestCase
{
    use RefreshDatabase;

    private function attempt(string $email, string $password, string $ip = '127.0.0.1')
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip])
            ->postJson('/api/v1/login', ['email' => $email, 'password' => $password]);
    }

    private function makeUser(array $attributes = []): User
    {
        return User::factory()->create(array_merge([
            'email' => 'staff@ecg-exam.local',
            'password' => 'correct-password',
        ], $attributes));
    }

    public function test_three_failures_from_different_ips_lock_the_account(): void
    {
        $user = $this->makeUser();

        $this->attempt($user->email, 'wrong-1', '10.0.0.1')->assertStatus(401);
        $this->attempt($user->email, 'wrong-2', '10.0.0.2')->assertStatus(401);
        $this->attempt($user->email, 'wrong-3', '10.0.0.3')
            ->assertStatus(423)
            ->assertJson(['success' => false]);

        $this->assertNotNull($user->fresh()->locked_at);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'auth.account.locked',
            'entity_id' => $user->id,
        ]);
    }

    public function test_the_failure_count_does_not_reset_with_time(): void
    {
        $user = $this->makeUser();

        $this->attempt($user->email, 'wrong-1')->assertStatus(401);

        $this->travel(2)->hours();
        $this->attempt($user->email, 'wrong-2')->assertStatus(401);

        $this->travel(3)->days();
        $this->attempt($user->email, 'wrong-3')->assertStatus(423);

        $this->assertTrue($user->fresh()->isLocked());
    }

    public function test_a_locked_account_rejects_even_the_correct_password(): void
    {
        $user = $this->makeUser(['locked_at' => now(), 'failed_login_attempts' => 3]);

        $this->attempt($user->email, 'correct-password')->assertStatus(423);

        $this->assertGuest('web');
    }

    public function test_a_successful_login_resets_the_consecutive_count(): void
    {
        // More than 5 login calls in this test; keep the per-minute throttle
        // out of the way (it has its own tests).
        config(['app.login_throttle_per_minute' => 50]);
        $user = $this->makeUser();

        $this->attempt($user->email, 'wrong-1')->assertStatus(401);
        $this->attempt($user->email, 'wrong-2')->assertStatus(401);
        // A correct password alone does not reset the count (2FA pending)...
        $this->attempt($user->email, 'correct-password')->assertOk();
        $this->assertSame(2, $user->fresh()->failed_login_attempts);

        // ...a fully completed sign-in (password + authenticator code) does.
        $this->signInWithTwoFactor($user->email, 'correct-password')->assertOk();
        $this->assertSame(0, $user->fresh()->failed_login_attempts);
        auth()->guard('web')->logout();

        // Two more failures are not enough to lock: the count started over.
        $this->attempt($user->email, 'wrong-3')->assertStatus(401);
        $this->attempt($user->email, 'wrong-4')->assertStatus(401);
        $this->assertFalse($user->fresh()->isLocked());
    }

    public function test_it_admin_can_unlock_an_account(): void
    {
        $itAdmin = User::factory()->superadmin()->create();
        $user = $this->makeUser(['locked_at' => now(), 'failed_login_attempts' => 3]);

        $this->actingAs($itAdmin)
            ->postJson("/api/v1/users/{$user->id}/unlock")
            ->assertOk()
            ->assertJsonPath('data.locked_at', null)
            ->assertJsonPath('data.failed_login_attempts', 0);

        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $itAdmin->id,
            'action' => 'user.unlocked',
            'entity_id' => $user->id,
        ]);

        // Unlocked user can log in again - in a fresh session.
        auth()->guard('web')->logout();
        $this->attempt($user->email, 'correct-password')->assertOk();
    }

    public function test_non_it_admins_cannot_unlock_accounts(): void
    {
        $user = $this->makeUser(['locked_at' => now(), 'failed_login_attempts' => 3]);

        foreach ([UserRole::Moderator, UserRole::Examiner] as $role) {
            $actor = User::factory()->create(['role' => $role]);

            $this->actingAs($actor)
                ->postJson("/api/v1/users/{$user->id}/unlock")
                ->assertStatus(403);
        }

        $this->assertTrue($user->fresh()->isLocked());
    }

    public function test_artisan_command_unlocks_an_account(): void
    {
        $user = $this->makeUser(['locked_at' => now(), 'failed_login_attempts' => 3]);

        $this->artisan('user:unlock', ['email' => $user->email])
            ->expectsOutput("{$user->email} has been unlocked.")
            ->assertExitCode(0);

        $this->assertFalse($user->fresh()->isLocked());
        $this->assertSame(0, $user->fresh()->failed_login_attempts);
    }

    public function test_inactive_status_is_not_revealed_without_the_correct_password(): void
    {
        $user = $this->makeUser(['status' => 'inactive']);

        $this->attempt($user->email, 'wrong-password')
            ->assertStatus(401)
            ->assertJson(['message' => 'Invalid credentials.']);
    }

    public function test_unknown_emails_do_not_error(): void
    {
        $this->attempt('nobody@ecg-exam.local', 'whatever')->assertStatus(401);

        $this->assertSame(0, DB::table('users')->where('locked_at', '!=', null)->count());
    }
}
