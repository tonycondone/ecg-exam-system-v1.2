<?php

namespace App\Services;

use App\Models\User;
use App\Models\WebauthnCredential;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use JsonException;
use lbuchs\WebAuthn\WebAuthn;
use RuntimeException;

/**
 * Passkeys (WebAuthn) as the second sign-in factor: after a correct password
 * the browser talks to an authenticator - a phone scanned via QR code (the
 * default), Windows Hello, Touch ID, Android biometrics or a security key -
 * and the server verifies the signed assertion against the stored public
 * key - no 6-digit code to type.
 *
 * lbuchs/webauthn is driven statelessly: every verification method takes the
 * challenge it must check against, which we keep inside the same encrypted
 * login challenge token the TOTP flow already uses. Nothing is held in a
 * server-side session between the options and verify requests.
 */
class PasskeyService
{
    private const PURPOSE_LOGIN = 'login-passkey';

    private const PURPOSE_REGISTER = 'register-passkey';

    public const CHALLENGE_TTL = 300;

    public function rpName(): string
    {
        return (string) config('app.webauthn_rp_name', config('app.name', 'ECG Exam System'));
    }

    public function rpId(): string
    {
        // WEBAUTHN_RP_ID must be set in .env for production; no fallback to
        // localhost as it would prevent passkeys from working on real domains.
        // In local development, config('app.webauthn_rp_id') will be '' which
        // the WebAuthn library handles by using the origin host.
        $rpId = (string) config('app.webauthn_rp_id');

        if ($rpId === '') {
            throw new RuntimeException('WEBAUTHN_RP_ID must be configured in .env');
        }

        return $rpId;
    }

    /**
     * base64url matches what navigator.credentials puts in JSON.
     */
    private function server(): WebAuthn
    {
        return new WebAuthn($this->rpName(), $this->rpId(), ['none'], true);
    }

    public static function toBase64Url(string $binary): string
    {
        return rtrim(strtr(base64_encode($binary), '+/', '-_'), '=');
    }

    public static function fromBase64Url(string $encoded): string
    {
        return base64_decode(strtr($encoded, '-_', '+/') . str_repeat('=', (4 - strlen($encoded) % 4) % 4), true) ?: '';
    }

    /**
     * Stable binary user handle (8 bytes, big-endian) for WebAuthn.
     */
    private function userHandle(User $user): string
    {
        return pack('J', (int) $user->getKey());
    }

    private function existingIds(User $user): array
    {
        return $user->passkeys()->pluck('credential_id')
            ->map(fn (string $id) => self::fromBase64Url($id))
            ->all();
    }

    /**
     * Opaque token binding the ceremony challenge to the user who just
     * proved their password. Same construction as TwoFactorService's
     * challenge: encrypted + authenticated with APP_KEY, short-lived.
     */
    public function issueToken(User $user, string $purpose, string $challengeBinary): string
    {
        return Crypt::encryptString(json_encode([
            'purpose' => $purpose,
            'user_id' => $user->getKey(),
            'challenge' => base64_encode($challengeBinary),
            'expires_at' => now()->addSeconds(self::CHALLENGE_TTL)->getTimestamp(),
        ]));
    }

    /**
     * Resolve a token back to its user + challenge, or null if invalid.
     */
    public function resolveToken(?string $token, string $purpose): ?array
    {
        if (! $token) {
            return null;
        }

        try {
            $payload = json_decode(Crypt::decryptString($token), true, flags: JSON_THROW_ON_ERROR);
        } catch (DecryptException|JsonException) {
            return null;
        }

        if (($payload['purpose'] ?? null) !== $purpose
            || ($payload['expires_at'] ?? 0) < now()->getTimestamp()) {
            return null;
        }

        $user = User::find($payload['user_id'] ?? null);

        if (! $user || $user->status !== 'active') {
            return null;
        }

        return [
            'user' => $user,
            'challenge' => base64_decode($payload['challenge'] ?? '', true) ?: '',
        ];
    }

    public function purposeLogin(): string
    {
        return self::PURPOSE_LOGIN;
    }

    public function purposeRegister(): string
    {
        return self::PURPOSE_REGISTER;
    }

    /**
     * WebAuthn Level 3 credential hints: open the browser's passkey dialog
     * on the phone-QR (hybrid) flow instead of prompting for a USB security
     * key. Hints are advisory guidance, not a restriction - browsers that
     * predate them ignore the field, and they only take effect while
     * authenticatorAttachment is left unset, which both ceremonies do.
     *
     * Ordered by priority: scan a QR code with a phone first, this device's
     * own authenticator (Windows Hello, Touch ID) as the fallback.
     */
    private function withHints(array $options): array
    {
        $options['hints'] = ['hybrid', 'client-device'];

        return $options;
    }

    /**
     * Options for navigator.credentials.get (login assertion).
     */
    public function assertionOptions(User $user): array
    {
        $server = $this->server();

        $args = $server->getGetArgs(
            $this->existingIds($user),
            60,
            true, true, true, true, true,
            'required',
        );

        return [
            'options' => $this->withHints(json_decode(json_encode($args->publicKey), true)),
            'challenge' => $server->getChallenge()->getBinaryString(),
        ];
    }

    /**
     * Options for navigator.credentials.create (first-time enrolment).
     */
    public function creationOptions(User $user): array
    {
        $server = $this->server();

        $args = $server->getCreateArgs(
            $this->userHandle($user),
            $user->email,
            $user->name,
            60,
            'preferred',
            'required',
            null,
            $this->existingIds($user),
        );

        return [
            'options' => $this->withHints(json_decode(json_encode($args->publicKey), true)),
            'challenge' => $server->getChallenge()->getBinaryString(),
        ];
    }

    /**
     * Verify a login assertion. Returns true on success and bumps the
     * stored signature counter so a replayed or cloned authenticator is
     * rejected on the next use.
     */
    public function verifyAssertion(
        WebauthnCredential $credential,
        string $challengeBinary,
        string $clientDataJson,
        string $authenticatorData,
        string $signature,
    ): bool {
        $server = $this->server();

        $server->processGet(
            $clientDataJson,
            $authenticatorData,
            $signature,
            $credential->public_key,
            $challengeBinary,
            $credential->counter ?: null,
            'required',
            true,
        );

        $counter = $server->getSignatureCounter();
        $credential->forceFill([
            'counter' => $counter ?? $credential->counter,
            'last_used_at' => now(),
        ])->save();

        return true;
    }

    /**
     * Verify a registration attestation and return the credential data to
     * persist (credential id, PEM public key, counter, AAGUID).
     */
    public function verifyCreation(
        string $challengeBinary,
        string $clientDataJson,
        string $attestationObject,
    ): object {
        $server = $this->server();

        return $server->processCreate(
            $clientDataJson,
            $attestationObject,
            $challengeBinary,
            'required',
            true,
            false,
            false,
        );
    }
}
