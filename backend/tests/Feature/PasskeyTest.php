<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\WebauthnCredential;
use App\Services\PasskeyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use OpenSSLAsymmetricKey;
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
        // The dialog must open on the phone-QR (hybrid) flow, not a USB key.
        $this->assertSame(['hybrid', 'client-device'], $data['public_key']['hints']);
        $this->assertNotEmpty($data['challenge_token']);
        // Options alone must not sign anyone in.
        $this->assertGuest('web');
    }

    public function test_register_options_prefer_the_phone_qr_flow_without_pinning_an_attachment(): void
    {
        $user = $this->makeUser();
        $challenge = $this->passwordStep($user)['challenge_token'];

        $data = $this->postJson('/api/v1/login/passkey/register/options', ['challenge_token' => $challenge])
            ->assertOk()
            ->json('data');

        $this->assertNotEmpty($data['public_key']['challenge']);
        $this->assertSame(
            'required',
            $data['public_key']['authenticatorSelection']['userVerification'],
        );
        // Credential hints only steer the browser while no
        // authenticatorAttachment restriction is present - pin both so the
        // enrolment dialog stays on the phone-QR (hybrid) flow.
        $this->assertSame(['hybrid', 'client-device'], $data['public_key']['hints']);
        $this->assertArrayNotHasKey('authenticatorAttachment', $data['public_key']);
        $this->assertNotEmpty($data['challenge_token']);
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

    public function test_a_passkey_only_account_is_never_offered_the_authenticator_code(): void
    {
        // The setup screen generated a secret the user never scanned, then
        // they enrolled a passkey instead - the exact reported scenario.
        $user = $this->makeUser(['two_factor_secret' => 'JBSWY3DPEHPK3PXP']);
        $this->enrolPasskey($user);

        $challenge = $this->passwordStep($user);

        // A second factor exists (the passkey), so no re-enrolment screen -
        // but there is no TOTP code either, so the sign-in screen must not
        // ask for one (wrong guesses would count towards the lockout).
        $this->assertFalse($challenge['setup_required']);
        $this->assertTrue($challenge['passkey_available']);
        $this->assertFalse($challenge['totp_available']);
    }

    public function test_an_it_admin_reset_also_removes_the_users_passkeys(): void
    {
        $user = $this->makeUser();
        $this->enrolPasskey($user);
        $itAdmin = User::factory()->superadmin()->create();

        $this->actingAs($itAdmin)
            ->postJson("/api/v1/users/{$user->id}/reset-two-factor")
            ->assertOk();

        // A passkey on a lost device must stop working; the user enrols again.
        $this->assertSame(0, $user->passkeys()->count());
        $this->assertFalse($user->fresh()->hasTwoFactorEnabled());
    }

    public function test_a_passkey_only_account_counts_as_fully_enrolled(): void
    {
        $user = $this->makeUser(['two_factor_secret' => 'JBSWY3DPEHPK3PXP']);
        $this->enrolPasskey($user);
        $user = $user->fresh();

        $this->assertNull($user->two_factor_confirmed_at);
        $this->assertFalse($user->hasAuthenticatorApp());
        $this->assertTrue($user->hasTwoFactorEnabled());

        // Both status views agree the account is fully enrolled: no forced
        // re-enrolment screen and correct IT-admin console counts.
        $this->assertSame('active', $user->accountStatus());
        $this->assertSame(
            [$user->id],
            User::query()->withAccountStatus('active')->whereKey($user->id)->pluck('id')->all(),
        );
        $this->assertEmpty(
            User::query()->withAccountStatus('pending')->whereKey($user->id)->pluck('id')->all(),
        );
    }

    public function test_enrolling_a_passkey_does_not_confirm_the_authenticator_app(): void
    {
        $user = $this->makeUser(['two_factor_secret' => 'JBSWY3DPEHPK3PXP']);

        $this->withHeaders(self::SPA);
        $challenge = $this->passwordStep($user)['challenge_token'];
        $options = $this->postJson('/api/v1/login/passkey/register/options', ['challenge_token' => $challenge])
            ->assertOk()
            ->json('data');

        $rpId = (string) config('app.webauthn_rp_id', 'localhost');
        $clientData = json_encode([
            'type' => 'webauthn.create',
            'challenge' => $options['public_key']['challenge'],
            'origin' => ($rpId === 'localhost' ? 'http://' : 'https://') . $rpId,
        ]);

        $this->postJson('/api/v1/login/passkey/register/verify', [
            'challenge_token' => $options['challenge_token'],
            'client_data' => PasskeyService::toBase64Url($clientData),
            'attestation_object' => PasskeyService::toBase64Url($this->noneAttestation($rpId, random_bytes(32), self::WINDOWS_HELLO_AAGUID)),
        ])
            ->assertOk()
            ->assertJsonPath('data.user.email', $user->email);

        // A real authenticator model ID is raw bytes (not valid text): stored
        // as hex, so MySQL accepts it (raw bytes failed every registration).
        $this->assertSame(bin2hex(self::WINDOWS_HELLO_AAGUID), $user->passkeys()->value('aaguid'));

        $user = $user->fresh();
        $this->assertTrue($user->passkeys()->exists());
        // Enrolling a passkey must NOT mark the never-scanned authenticator
        // app as confirmed - that is exactly what made the sign-in screen
        // demand a code the user could never produce.
        $this->assertNull($user->two_factor_confirmed_at);
        $this->assertFalse($user->hasAuthenticatorApp());
        $this->assertTrue($user->hasTwoFactorEnabled());
        $this->assertAuthenticated('web');

        // The next sign-in challenge reflects the real state.
        $this->assertFalse($this->passwordStep($user)['totp_available']);
    }

    /** Windows Hello's authenticator model ID (08987058-cadc-4b81-b6e1-30de50dcbe96). */
    private const WINDOWS_HELLO_AAGUID = "\x08\x98\x70\x58\xca\xdc\x4b\x81\xb6\xe1\x30\xde\x50\xdc\xbe\x96";

    /** The SPA's own origin, so the request gets a cookie session like the real sign-in. */
    private const SPA = ['Referer' => 'http://localhost'];

    public function test_a_valid_passkey_assertion_signs_the_user_in(): void
    {
        $user = $this->makeUser();
        [$credential, $privateKey] = $this->enrolRealPasskey($user);

        $this->withHeaders(self::SPA);
        $challenge = $this->passwordStep($user)['challenge_token'];
        $options = $this->postJson('/api/v1/login/passkey/options', ['challenge_token' => $challenge])
            ->assertOk()
            ->json('data');

        $this->postJson('/api/v1/login/passkey/verify', [
            'challenge_token' => $options['challenge_token'],
            'credential_id' => $credential->credential_id,
            ...$this->signedAssertion($options['public_key']['challenge'], $privateKey),
        ])
            ->assertOk()
            ->assertJsonPath('data.user.email', $user->email);

        // A fully valid assertion must actually create the SPA session -
        // the success step that used to fatal on an undefined
        // PasskeyController::completeLogin().
        $this->assertAuthenticated('web');
    }

    /**
     * A real ES256 credential: the private key stays in the test so it can
     * produce a genuine signed assertion, while the stored public half is
     * exactly what an enrolled passkey's row looks like.
     */
    /**
     * A throwaway P-256 key pair used only by these tests (generated once,
     * never used anywhere else). The credential row stores the public half
     * exactly as an enrolled passkey's row does, and the private half lets
     * the test produce a genuine signed assertion. A static key also keeps
     * the test independent of openssl key generation, which some minimal
     * PHP installs refuse to do.
     */
    private const TEST_PRIVATE_KEY = "-----BEGIN PRIVATE KEY-----\n"
        . "MIGHAgEAMBMGByqGSM49AgEGCCqGSM49AwEHBG0wawIBAQQgdgXpONRh5F6ENYVn\n"
        . "iSWQ3VI5RkA1DhAE2Uw0bPT75tShRANCAAQwBg7c1VqY4V3Awfsojg13bcR1O+VU\n"
        . "waQ0vm/lbtQvkKG7Ax05INxTQ61hxXOym+RofpPVBQi048IcousAyJqq\n"
        . "-----END PRIVATE KEY-----\n";

    private function enrolRealPasskey(User $user): array
    {
        $key = openssl_pkey_get_private(self::TEST_PRIVATE_KEY);
        $this->assertNotFalse($key, 'Test key could not be loaded - openssl issue.');

        $credential = $user->passkeys()->create([
            'credential_id' => PasskeyService::toBase64Url(random_bytes(32)),
            'public_key' => openssl_pkey_get_details($key)['key'],
            'counter' => 0,
            'name' => 'Phone passkey',
        ]);

        return [$credential, $key];
    }

    /**
     * What a phone's authenticator returns for navigator.credentials.get:
     * client data bound to the issued challenge, UP|UV authenticator data
     * over the RP id, and a real ES256 signature over
     * authenticatorData || SHA-256(clientData).
     */
    private function signedAssertion(string $challengeBase64Url, OpenSSLAsymmetricKey $privateKey): array
    {
        $rpId = (string) config('app.webauthn_rp_id', 'localhost');
        $clientData = json_encode([
            'type' => 'webauthn.get',
            'challenge' => $challengeBase64Url,
            'origin' => ($rpId === 'localhost' ? 'http://' : 'https://') . $rpId,
        ]);

        $authenticatorData = hash('sha256', $rpId, true)
            . chr(0x01 | 0x04)   // UP (user present) | UV (user verified)
            . pack('N', 0);      // signature counter

        $signed = openssl_sign(
            $authenticatorData . hash('sha256', $clientData, true),
            $signature,
            $privateKey,
            OPENSSL_ALGO_SHA256,
        );
        $this->assertTrue($signed, 'Could not sign the test assertion - openssl issue.');

        return [
            'client_data' => PasskeyService::toBase64Url($clientData),
            'authenticator_data' => PasskeyService::toBase64Url($authenticatorData),
            'signature' => PasskeyService::toBase64Url($signature),
        ];
    }

    /**
     * A structurally valid "none"-attestation registration response: real
     * rpIdHash, AT|UP|UV flags, counter, AAGUID, credential id and a CBOR
     * COSE EC2 public key. Attestation "none" involves no signature, so the
     * test's key pair is not needed here.
     */
    private function noneAttestation(string $rpId, string $credentialIdBinary, string $aaguid = ''): string
    {
        $details = openssl_pkey_get_details(openssl_pkey_get_private(self::TEST_PRIVATE_KEY));
        $x = $details['ec']['x'];
        $y = $details['ec']['y'];

        // COSE_Key map: {1: kty EC2, 3: alg ES256, -1: crv P-256, -2: x, -3: y}
        $cose = "\xa5"
            . "\x01\x02"
            . "\x03\x26"
            . "\x20\x01"
            . "\x21\x58\x20" . $x
            . "\x22\x58\x20" . $y;

        $authData = hash('sha256', $rpId, true)
            . chr(0x40 | 0x01 | 0x04)  // AT | UP | UV
            . pack('N', 0)             // signature counter
            . ($aaguid !== '' ? $aaguid : str_repeat("\0", 16)) // AAGUID (all zero for "none")
            . pack('n', strlen($credentialIdBinary)) . $credentialIdBinary
            . $cose;

        return "\xa3"
            . "\x63fmt\x64none"
            . "\x68authData\x58" . chr(strlen($authData)) . $authData
            . "\x67attStmt\xa0";
    }
}
