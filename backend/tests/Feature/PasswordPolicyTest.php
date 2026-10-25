<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Password strength (Password::defaults() in AppServiceProvider) and the
 * login timing equaliser for unknown emails.
 */
class PasswordPolicyTest extends TestCase
{
    use RefreshDatabase;

    private function createUserWithPassword(string $password)
    {
        $itAdmin = User::factory()->superadmin()->create();

        return $this->actingAs($itAdmin)->postJson('/api/v1/users', [
            'name' => 'Policy Test',
            'email' => 'policy.test@ecg-exam.local',
            'password' => $password,
            'role' => 'examiner',
            'directorate_id' => \App\Models\Directorate::factory()->create()->id,
        ]);
    }

    public function test_weak_passwords_are_rejected(): void
    {
        foreach ([
            'Short1A',          // under 10 characters
            'alllowercase1',    // no uppercase
            'ALLUPPERCASE1',    // no lowercase
            'NoNumbersHere',    // no digit
            '1234567890',       // no letters
        ] as $weak) {
            $this->createUserWithPassword($weak)
                ->assertStatus(422)
                ->assertJsonValidationErrors(['password']);
        }
    }

    public function test_a_strong_password_is_accepted(): void
    {
        $this->createUserWithPassword('StrongerPass2026')->assertCreated();
    }

    public function test_breached_passwords_are_rejected(): void
    {
        config(['auth.password_breach_check' => true]);

        $password = 'Password12345';
        $hash = strtoupper(sha1($password));

        Http::fake([
            'api.pwnedpasswords.com/range/' . substr($hash, 0, 5) => Http::response(
                substr($hash, 5) . ":52345\r\n0000000000000000000000000000000000A:1",
            ),
        ]);

        $this->createUserWithPassword($password)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['password']);

        // Only the 5-character hash prefix ever leaves the server.
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/range/' . substr($hash, 0, 5)));
    }

    public function test_breach_service_outage_does_not_block_password_changes(): void
    {
        config(['auth.password_breach_check' => true]);

        Http::fake(['api.pwnedpasswords.com/*' => Http::response('', 503)]);

        $this->createUserWithPassword('StrongerPass2026')->assertCreated();
    }

    public function test_temporary_password_reset_follows_the_policy(): void
    {
        $itAdmin = User::factory()->superadmin()->create();
        $user = User::factory()->create();

        $this->actingAs($itAdmin)
            ->postJson("/api/v1/users/{$user->id}/reset-password", ['password' => 'weakpass'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['password']);
    }

    public function test_new_own_password_follows_the_policy(): void
    {
        $user = User::factory()->create(['password' => 'TempPassword1']);
        $user->forceFill(['must_change_password' => true])->save();

        $this->actingAs($user)->postJson('/api/v1/me/password', [
            'current_password' => 'TempPassword1',
            'password' => 'weakpass',
            'password_confirmation' => 'weakpass',
        ])->assertStatus(422)->assertJsonValidationErrors(['password']);
    }

    public function test_unknown_email_still_performs_a_password_hash_check(): void
    {
        $rounds = (int) config('hashing.bcrypt.rounds');
        Cache::forget("auth.dummy_password_hash.{$rounds}");

        $this->postJson('/api/v1/login', [
            'email' => 'nobody@ecg-exam.local',
            'password' => 'Whatever12345',
        ])->assertStatus(401)->assertJson(['message' => 'Invalid credentials.']);

        // The dummy hash (same bcrypt cost as real accounts) was generated and
        // checked against, so this path costs the same as a wrong password.
        $dummy = Cache::get("auth.dummy_password_hash.{$rounds}");
        $this->assertNotNull($dummy);
        $this->assertStringStartsWith(sprintf('$2y$%02d$', $rounds), $dummy);
    }

    public function test_unknown_and_known_emails_get_the_same_response(): void
    {
        User::factory()->create(['email' => 'real@ecg-exam.local', 'password' => 'RealPassword1']);

        $known = $this->postJson('/api/v1/login', ['email' => 'real@ecg-exam.local', 'password' => 'Wrong1234567']);
        $unknown = $this->postJson('/api/v1/login', ['email' => 'fake@ecg-exam.local', 'password' => 'Wrong1234567']);

        $this->assertSame($known->status(), $unknown->status());
        $this->assertSame($known->json('message'), $unknown->json('message'));
    }
}
