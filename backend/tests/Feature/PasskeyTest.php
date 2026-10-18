<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\WebauthnCredential;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Passkeys (WebAuthn) as the second sign-in factor. The security contract is
 * the same as the TOTP flow: a correct password only yields an encrypted
 * challenge, and no session or token exists until a signed assertion verifies.
 *
 * Full cryptographic verification needs a real authenticator, so these tests
 * pin the parts that matter without one: challenge-token gating, refusal of
 * unknown/expired challenges, no premature session, and lockout on failures.
 */
class PasskeyTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(array $attributes = []): User
    {
        return User::factory()->create(array_merge([
            'email' => 'staff@ecg-exam.local',
            'password' => 'CorrectPassword1',
        ], $attributes));
    }

    /**
     * A syntactically valid credential row (real keys are not needed here).
     */
    private function enrolPasskey(User $user, string $name = 'Test passkey'): WebauthnCredential
    {
        return $user->passkeys()->create([
            'credential_id' => bin2hex(random_bytes(32)),
            'public_key' => "-----BEGIN PUBLIC KEY-----\nMFkwEwYHKoZIzj0CAQYIKoZIzj0DAQcDQgAE\n-----END PUBLIC KEY-----\n",
            'counter' => 0,
            'name' => $name,
        ]);
    }

    private function passwordStep(User $user): array
    {
        return $this->postJson('/api/v1/login', [
            'email' => $user->email,
            'password' => 'CorrectPassword1',
        ])->assertOk()->json('data');
    }

    public function test_login_options_requires_the_password_challenge(): void
    {
        $this->postJson('/api/v1/login/passkey/options', ['challenge_token' => 'forged'])
            ->assertStatus(401);
    }

    public function test_login_options_is_refused_without_a_passkey(): void
    {
        $user = $this->makeUser();
        $challenge = $this->passwordStep($user)['challenge_token'];

        $this->postJson('/api/v1/login/passkey/options', ['challenge_token' => $challenge])
            ->assertStatus(422)
            ->assertJsonPath('message', 'No passkey is registered for this account.');
    }

    public function test_login_options_returns_assertion_options_and_issues_a_new_challenge(): void
    {
        $user = $this->makeUser();
        $this->enrolPasskey($user);
        $challenge = $this->passwordStep($user)['challenge_token'];

        $response = $this->postJson('/api/v1/login/passkey/options', ['challenge_token' => $challenge])
            ->assertOk();

        $data = $response->json('data');

        $this->assertNotEmpty($data['public_key']['challenge']);
        $this->assertNotEmpty($data['public_key']['rpId']);
        $this->assertSame('required', $data['public_key']['userVerification']);
        $this->assertNotEmpty($data['challenge_token']);
        // Options alone must not sign anyone in.
        $this->assertGuest('web');
    }

    public function test_verify_rejects_an_expired_or_forged_challenge_without_signing_in(): void
    {
        $user = $this->makeUser();
        $this->enrolPasskey($user);

        $this->postJson('/api/v1/login/passkey/verify', [
            'challenge_token' => 'forged',
            'credential_id' => 'x',
            'client_data' => 'x',
            'authenticator_data' => 'x',
            'signature' => 'x',
        ])->assertStatus(401);

        $this->assertGuest('web');
        $this->assertSame(0, DB::table('personal_access_tokens')->count());
    }

    public function test_verify_with_an_unusable_assertion_fails_and_counts_towards_lockout(): void
    {
        $user = $this->makeUser();
        $credential = $this->enrolPasskey($user);
        $challenge = $this->passwordStep($user)['challenge_token'];

        $options = $this->postJson('/api/v1/login/passkey/options', ['challenge_token' => $challenge])
            ->assertOk()
            ->json('data');

        // Correct challenge + credential id, but a garbage assertion: the
        // signature check must fail and count towards the account lockout.
        $this->postJson('/api/v1/login/passkey/verify', [
            'challenge_token' => $options['challenge_token'],
            'credential_id' => $credential->credential_id,
            'client_data' => base64_encode(json_encode(['type' => 'webauthn.get'])),
            'authenticator_data' => base64_encode(random_bytes(37)),
            'signature' => base64_encode(random_bytes(64)),
        ])->assertStatus(422);

        $this->assertGuest('web');
        $this->assertSame(1, $user->fresh()->failed_login_attempts);
    }

    public function test_a_credential_must_belong_to_the_signing_in_user(): void
    {
        $user = $this->makeUser();
        $this->enrolPasskey($user);
        $other = $this->makeUser(['email' => 'other@ecg-exam.local']);
        $foreign = $this->enrolPasskey($other);

        $challenge = $this->passwordStep($user)['challenge_token'];
        $options = $this->postJson('/api/v1/login/passkey/options', ['challenge_token' => $challenge])
            ->assertOk()
            ->json('data');

        // Someone else's credential id is refused for this challenge.
        $this->postJson('/api/v1/login/passkey/verify', [
            'challenge_token' => $options['challenge_token'],
            'credential_id' => $foreign->credential_id,
            'client_data' => base64_encode('{}'),
            'authenticator_data' => base64_encode(random_bytes(37)),
            'signature' => base64_encode(random_bytes(64)),
        ])->assertStatus(422)
            ->assertJsonPath('message', 'That passkey is not recognised for this account.');
    }
}
