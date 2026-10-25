<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Regression tests for H3: the `api` rate limiter was defined but never
 * applied (no throttleApi() call), the login throttle was a single global
 * IP bucket, and trustProxies() fell back to '*' - which lets any direct
 * client spoof X-Forwarded-For to rotate the IP behind the login throttle
 * and to poison audit-log addresses.
 */
class RateLimitingTest extends TestCase
{
    use RefreshDatabase;

    public function test_api_requests_are_rate_limited_per_user(): void
    {
        config(['app.api_throttle_per_minute' => 3]);

        $user = User::factory()->create(['role' => UserRole::Examiner]);

        foreach (range(1, 3) as $i) {
            $this->actingAs($user)->getJson('/api/v1/me')->assertOk();
        }

        $this->actingAs($user)
            ->getJson('/api/v1/me')
            ->assertStatus(429);
    }

    public function test_login_attempts_are_rate_limited_per_email(): void
    {
        // Lift the account lockout out of the way so this exercises the
        // per-minute throttle on its own (lockout: AccountLockoutTest).
        config(['app.login_throttle_per_minute' => 3, 'app.login_max_attempts' => 100]);

        $user = User::factory()->create(['password' => 'secret-password']);

        $payload = ['email' => $user->email, 'password' => 'wrong-password'];

        foreach (range(1, 3) as $i) {
            $this->postJson('/api/v1/login', $payload)->assertStatus(401);
        }

        $this->postJson('/api/v1/login', $payload)->assertStatus(429);

        // A different email address is not caught by the same bucket.
        $other = User::factory()->create(['password' => 'secret-password']);

        $this->postJson('/api/v1/login', [
            'email' => $other->email,
            'password' => 'wrong-password',
        ])->assertStatus(401);
    }

    /**
     * A correct password: the challenge token for the second sign-in step.
     */
    private function challengeFor(User $user): string
    {
        return $this->postJson('/api/v1/login', ['email' => $user->email, 'password' => 'secret-password'])
            ->assertOk()
            ->json('data.challenge_token');
    }

    public function test_the_second_sign_in_step_is_limited_per_sign_in_not_per_shared_ip(): void
    {
        config(['app.two_factor_throttle_per_minute' => 3]);

        // Two colleagues behind the same office IP (every test request comes from 127.0.0.1).
        $ama = User::factory()->create(['password' => 'secret-password']);
        $kofi = User::factory()->create(['password' => 'secret-password']);
        $amaChallenge = $this->challengeFor($ama);
        $kofiChallenge = $this->challengeFor($kofi);

        // Neither has a passkey, so each request is refused (422) but still counted.
        foreach (range(1, 3) as $i) {
            $this->postJson('/api/v1/login/passkey/options', ['challenge_token' => $amaChallenge])->assertStatus(422);
        }
        $this->postJson('/api/v1/login/passkey/options', ['challenge_token' => $amaChallenge])->assertStatus(429);

        // Ama's used-up tries don't touch Kofi's.
        $this->postJson('/api/v1/login/passkey/options', ['challenge_token' => $kofiChallenge])->assertStatus(422);
    }

    public function test_a_flood_of_made_up_challenges_from_one_ip_is_stopped(): void
    {
        config(['app.two_factor_ip_throttle_per_minute' => 5]);

        foreach (range(1, 5) as $i) {
            $this->postJson('/api/v1/login/two-factor', ['challenge_token' => "forged-{$i}", 'code' => '123456'])
                ->assertStatus(401);
        }

        $this->postJson('/api/v1/login/two-factor', ['challenge_token' => 'forged-6', 'code' => '123456'])
            ->assertStatus(429);
    }

    public function test_forwarded_for_header_cannot_spoof_the_client_ip(): void
    {
        $user = User::factory()->create([
            'password' => 'secret-password',
            'status' => 'active',
        ]);

        $response = $this->signInWithTwoFactor($user->email, 'secret-password', [
            'X-Forwarded-For' => '203.0.113.77',
            'X-Real-IP' => '203.0.113.78',
        ]);

        $response->assertOk();

        // With no TRUSTED_PROXIES configured the forwarded headers must be
        // ignored: the audit log keeps the real peer address instead of the
        // attacker-supplied one.
        $loggedIp = DB::table('audit_logs')
            ->where('user_id', $user->id)
            ->where('action', 'auth.login')
            ->value('ip_address');

        $this->assertNotNull($loggedIp);
        $this->assertNotSame('203.0.113.77', $loggedIp);
        $this->assertSame('127.0.0.1', $loggedIp);
    }
}
