<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

/**
 * Two-factor authentication (TOTP / Microsoft Authenticator), required for
 * every account: a correct password only yields a challenge, and no session
 * or token exists until a valid authenticator code is verified.
 */
class TwoFactorTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(array $attributes = []): User
    {
        return User::factory()->create(array_merge([
            'email' => 'staff@ecg-exam.local',
            'password' => 'CorrectPassword1',
        ], $attributes));
    }

    private function passwordStep(User $user): array
    {
        return $this->postJson('/api/v1/login', [
            'email' => $user->email,
            'password' => 'CorrectPassword1',
        ])->assertOk()->json('data');
    }

    private function enrol(User $user): void
    {
        $this->signInWithTwoFactor($user->email, 'CorrectPassword1')->assertOk();
        $this->app['auth']->forgetGuards();
        auth()->guard('web')->logout();
    }

    public function test_correct_password_alone_does_not_sign_in_or_issue_a_token(): void
    {
        $user = $this->makeUser();

        $response = $this->postJson('/api/v1/login', [
            'email' => $user->email,
            'password' => 'CorrectPassword1',
        ]);

        $response->assertOk()
            ->assertJsonPath('data.two_factor_required', true)
            ->assertJsonPath('data.setup_required', true)
            ->assertJsonMissingPath('data.user')
            ->assertJsonMissingPath('data.token');

        $this->assertNotEmpty($response->json('data.challenge_token'));
        $this->assertGuest('web');
        $this->assertSame(0, DB::table('personal_access_tokens')->count());
        $this->assertDatabaseMissing('audit_logs', ['action' => 'auth.login', 'user_id' => $user->id]);
    }

    public function test_setup_returns_a_qr_code_and_stores_the_secret_encrypted(): void
    {
        $user = $this->makeUser();
        $challenge = $this->passwordStep($user)['challenge_token'];

        $setup = $this->postJson('/api/v1/login/two-factor/setup', ['challenge_token' => $challenge])
            ->assertOk()
            ->json('data');

        $this->assertStringStartsWith('data:image/svg+xml;base64,', $setup['qr_code']);
        $this->assertStringStartsWith('data:image/svg+xml;base64,', $setup['qr_code']);
        $this->assertSame($user->email, $setup['account']);

        $raw = DB::table('users')->where('id', $user->id)->value('two_factor_secret');
        // Secret is stored encrypted; verify it differs from plaintext (challenge token)
        $this->assertNotSame($challenge, $raw, 'stored secret is encrypted');

        // Not confirmed until a valid code is entered.
        $this->assertFalse($user->fresh()->hasTwoFactorEnabled());
    }

    public function test_valid_code_completes_sign_in_and_confirms_enrolment(): void
    {
        $user = $this->makeUser();

        $this->signInWithTwoFactor($user->email, 'CorrectPassword1')
            ->assertOk()
            ->assertJsonPath('data.user.email', $user->email)
            ->assertJsonPath('data.user.two_factor_enabled', true)
            // Non-SPA client: the API token only appears after the code step.
            ->assertJsonStructure(['data' => ['user', 'token']]);

        $this->assertTrue($user->fresh()->hasTwoFactorEnabled());
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.two_factor.enabled', 'user_id' => $user->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.login', 'user_id' => $user->id]);
    }

    public function test_enrolled_users_are_not_offered_setup_again(): void
    {
        $user = $this->makeUser();
        $this->enrol($user);

        $challenge = $this->passwordStep($user);
        $this->assertFalse($challenge['setup_required']);
        // The authenticator app is enrolled, so the code entry stays offered.
        $this->assertTrue($challenge['totp_available']);

        $this->postJson('/api/v1/login/two-factor/setup', ['challenge_token' => $challenge['challenge_token']])
            ->assertStatus(409);
    }

    public function test_wrong_code_is_rejected(): void
    {
        $user = $this->makeUser();
        $this->enrol($user);
        $challenge = $this->passwordStep($user)['challenge_token'];

        $this->postJson('/api/v1/login/two-factor', ['challenge_token' => $challenge, 'code' => '000000'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['code'])
            ->assertJsonPath('attempts_left', 2);

        $this->assertGuest('web');
        $this->assertSame(1, $user->fresh()->failed_login_attempts);
    }

    public function test_three_wrong_codes_lock_the_account(): void
    {
        $user = $this->makeUser();
        $this->enrol($user);
        $challenge = $this->passwordStep($user)['challenge_token'];

        foreach (['111111', '222222'] as $code) {
            $this->postJson('/api/v1/login/two-factor', ['challenge_token' => $challenge, 'code' => $code])
                ->assertStatus(422);
        }

        $this->postJson('/api/v1/login/two-factor', ['challenge_token' => $challenge, 'code' => '333333'])
            ->assertStatus(423);

        $this->assertTrue($user->fresh()->isLocked());

        // Even the correct code is refused once locked.
        $this->postJson('/api/v1/login/two-factor', [
            'challenge_token' => $challenge,
            'code' => $this->currentTwoFactorCode($user),
        ])->assertStatus(423);
    }

    public function test_a_code_cannot_be_used_twice(): void
    {
        $user = $this->makeUser();
        $this->enrol($user);

        // Exactly the code the enrolment sign-in consumed (derived from the
        // stored step, so the test is stable across a 30 s boundary).
        $user->refresh();
        $usedCode = app(Google2FA::class)->oathTotp($user->two_factor_secret, $user->two_factor_last_used_step);
        $challenge = $this->passwordStep($user)['challenge_token'];

        $this->postJson('/api/v1/login/two-factor', ['challenge_token' => $challenge, 'code' => $usedCode])
            ->assertStatus(422);
    }

    public function test_expired_challenge_is_rejected(): void
    {
        $user = $this->makeUser();
        $this->enrol($user);
        $challenge = $this->passwordStep($user)['challenge_token'];

        $this->travel(config('auth.two_factor.challenge_ttl') + 1)->seconds();

        $this->postJson('/api/v1/login/two-factor', [
            'challenge_token' => $challenge,
            'code' => $this->currentTwoFactorCode($user),
        ])->assertStatus(401);
    }

    public function test_forged_or_tampered_challenge_is_rejected(): void
    {
        $user = $this->makeUser();
        $this->enrol($user);
        $challenge = $this->passwordStep($user)['challenge_token'];

        foreach (['not-a-real-token', substr($challenge, 0, -4) . 'AAAA'] as $bad) {
            $this->postJson('/api/v1/login/two-factor', [
                'challenge_token' => $bad,
                'code' => $this->currentTwoFactorCode($user),
            ])->assertStatus(401);
        }
    }

    public function test_deactivated_user_cannot_finish_signing_in(): void
    {
        $user = $this->makeUser();
        $this->enrol($user);
        $challenge = $this->passwordStep($user)['challenge_token'];

        $user->update(['status' => 'inactive']);

        $this->postJson('/api/v1/login/two-factor', [
            'challenge_token' => $challenge,
            'code' => $this->currentTwoFactorCode($user),
        ])->assertStatus(401);
    }

    public function test_it_admin_can_reset_a_users_two_factor(): void
    {
        $itAdmin = User::factory()->superadmin()->create();
        $user = $this->makeUser();
        $this->enrol($user);
        $user->createToken('api');

        $this->actingAs($itAdmin)
            ->postJson("/api/v1/users/{$user->id}/reset-two-factor")
            ->assertOk()
            ->assertJsonPath('data.two_factor_enabled', false);

        $user->refresh();
        $this->assertNull($user->two_factor_secret);
        $this->assertSame(0, $user->tokens()->count());
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.two_factor_reset', 'entity_id' => $user->id]);

        $this->app['auth']->forgetGuards();
        auth()->guard('web')->logout();
        $this->assertTrue($this->passwordStep($user)['setup_required']);
    }

    public function test_only_it_admins_can_reset_two_factor(): void
    {
        $user = $this->makeUser();

        foreach ([UserRole::Moderator, UserRole::Examiner] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]))
                ->postJson("/api/v1/users/{$user->id}/reset-two-factor")
                ->assertStatus(403);
        }
    }

    public function test_artisan_command_resets_two_factor(): void
    {
        $user = $this->makeUser();
        $this->enrol($user);

        $this->artisan('user:reset-2fa', ['email' => $user->email])->assertExitCode(0);

        $this->assertFalse($user->fresh()->hasTwoFactorEnabled());
    }
}
