<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Concerns\CompletesLogins;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\WebauthnCredential;
use App\Services\AuditLogService;
use App\Services\PasskeyService;
use App\Services\TwoFactorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use lbuchs\WebAuthn\WebAuthnException;

/**
 * Passkey (WebAuthn) second factor. Mirrors the TOTP flow exactly: a correct
 * password yields an encrypted challenge, and the session is only created
 * once a signed assertion from the user's authenticator verifies.
 *
 * Public routes are gated by that challenge token, not by a session, so they
 * stay safe to expose before sign-in.
 */
class PasskeyController extends Controller
{
    use CompletesLogins;

    private const LOCKED_MESSAGE = 'Account locked after too many failed login attempts. Contact your Superadmin (IT).';

    private const EXPIRED_MESSAGE = 'Your sign-in session expired. Please sign in again.';

    /**
     * Options for the browser to prompt the user's authenticator (login).
     */
    public function loginOptions(Request $request, PasskeyService $passkeys, TwoFactorService $twoFactor): JsonResponse
    {
        $request->validate(['challenge_token' => ['required', 'string']]);

        $user = $twoFactor->userFromChallenge($request->input('challenge_token'));
        if (! $user) {
            return $this->error(self::EXPIRED_MESSAGE, [], 401);
        }
        if ($user->isLocked()) {
            return $this->error(self::LOCKED_MESSAGE, [], 423);
        }
        if (! $user->passkeys()->exists()) {
            return $this->error('No passkey is registered for this account.', [], 422);
        }

        ['options' => $options, 'challenge' => $challenge] = $passkeys->assertionOptions($user);

        return $this->success([
            'public_key' => $options,
            'challenge_token' => $passkeys->issueToken($user, $passkeys->purposeLogin(), $challenge),
            'expires_in' => PasskeyService::CHALLENGE_TTL,
        ]);
    }

    /**
     * Verify the signed assertion; only now is the session started.
     */
    public function loginVerify(Request $request, PasskeyService $passkeys): JsonResponse
    {
        $request->validate([
            'challenge_token' => ['required', 'string'],
            'credential_id' => ['required', 'string'],
            'client_data' => ['required', 'string'],
            'authenticator_data' => ['required', 'string'],
            'signature' => ['required', 'string'],
        ]);

        $resolved = $passkeys->resolveToken($request->input('challenge_token'), $passkeys->purposeLogin());
        if (! $resolved) {
            return $this->error(self::EXPIRED_MESSAGE, [], 401);
        }

        $user = $resolved['user'];
        if ($user->isLocked()) {
            AuditLogService::logFailedLogin($user, 'account_locked', $user->email);

            return $this->error(self::LOCKED_MESSAGE, [], 423);
        }

        $credential = $user->passkeys()
            ->where('credential_id', $request->input('credential_id'))
            ->first();

        if (! $credential) {
            return $this->error('That passkey is not recognised for this account.', [], 422);
        }

        try {
            $passkeys->verifyAssertion(
                $credential,
                $resolved['challenge'],
                PasskeyService::fromBase64Url($request->input('client_data')),
                PasskeyService::fromBase64Url($request->input('authenticator_data')),
                PasskeyService::fromBase64Url($request->input('signature')),
            );
        } catch (WebAuthnException) {
            // A wrong or replayed assertion counts towards the same
            // per-account lockout as a wrong password or code.
            $lockedNow = $user->registerFailedLogin();
            AuditLogService::logFailedLogin($user, 'invalid_passkey', $user->email);

            if ($lockedNow) {
                AuditLogService::log($user, 'auth.account.locked', $user, null, [
                    'failed_login_attempts' => $user->failed_login_attempts,
                ]);

                return $this->error(self::LOCKED_MESSAGE, [], 423);
            }

            return $this->error('That passkey could not be verified. Try again, or use your authenticator app.', [], 422);
        }

        return $this->completeLogin($request, $user);
    }

    /**
     * Creation options for a first-time passkey enrolment (login-time).
     */
    public function registerOptions(Request $request, PasskeyService $passkeys, TwoFactorService $twoFactor): JsonResponse
    {
        $request->validate([
            'challenge_token' => ['required', 'string'],
            'name' => ['nullable', 'string', 'max:100'],
        ]);

        $user = $twoFactor->userFromChallenge($request->input('challenge_token'));
        if (! $user) {
            return $this->error(self::EXPIRED_MESSAGE, [], 401);
        }
        if ($user->isLocked()) {
            return $this->error(self::LOCKED_MESSAGE, [], 423);
        }

        ['options' => $options, 'challenge' => $challenge] = $passkeys->creationOptions($user);

        return $this->success([
            'public_key' => $options,
            'challenge_token' => $passkeys->issueToken($user, $passkeys->purposeRegister(), $challenge),
            'expires_in' => PasskeyService::CHALLENGE_TTL,
        ]);
    }

    /**
     * Verify a new passkey, store it, then sign the user straight in.
     */
    public function registerVerify(Request $request, PasskeyService $passkeys): JsonResponse
    {
        $request->validate([
            'challenge_token' => ['required', 'string'],
            'client_data' => ['required', 'string'],
            'attestation_object' => ['required', 'string'],
            'name' => ['nullable', 'string', 'max:100'],
        ]);

        $resolved = $passkeys->resolveToken($request->input('challenge_token'), $passkeys->purposeRegister());
        if (! $resolved) {
            return $this->error(self::EXPIRED_MESSAGE, [], 401);
        }

        $user = $resolved['user'];

        try {
            $data = $passkeys->verifyCreation(
                $resolved['challenge'],
                PasskeyService::fromBase64Url($request->input('client_data')),
                PasskeyService::fromBase64Url($request->input('attestation_object')),
            );
        } catch (WebAuthnException) {
            return $this->error('That passkey could not be registered. Try again.', [], 422);
        }

        $credentialId = PasskeyService::toBase64Url($data->credentialId);

        // The authenticator refused a duplicate via excludeCredentials, but
        // guard against a replay of the same attestation anyway.
        if ($user->passkeys()->where('credential_id', $credentialId)->exists()) {
            return $this->error('That passkey is already registered.', [], 409);
        }

        $user->passkeys()->create([
            'credential_id' => $credentialId,
            'public_key' => $data->credentialPublicKey,
            'counter' => $data->signatureCounter ?? 0,
            'name' => $request->input('name') ?: 'Passkey',
            'aaguid' => self::aaguid($data->AAGUID ?? null),
        ]);

        // Deliberately NOT touching two_factor_confirmed_at: that flag means
        // "the authenticator APP was proven to work", and setting it here made
        // the sign-in screen ask passkey-only accounts for a TOTP code they
        // never set up (wrong guesses count towards the account lockout).
        // accountStatus()/withAccountStatus() count enrolled passkeys
        // directly, so no status flip is needed to enrol one.

        AuditLogService::log($user, 'auth.passkey.enabled', $user);

        return $this->completeLogin($request, $user);
    }

    /* ---- Signed-in management (Account page) --------------------------- */

    public function index(Request $request): JsonResponse
    {
        return $this->success($request->user()->passkeys()->latest('id')->get());
    }

    /**
     * Enrol an additional passkey while already signed in.
     */
    public function storeOptions(Request $request, PasskeyService $passkeys): JsonResponse
    {
        $request->validate(['name' => ['nullable', 'string', 'max:100']]);

        $user = $request->user();
        ['options' => $options, 'challenge' => $challenge] = $passkeys->creationOptions($user);

        return $this->success([
            'public_key' => $options,
            'challenge_token' => $passkeys->issueToken($user, $passkeys->purposeRegister(), $challenge),
            'expires_in' => PasskeyService::CHALLENGE_TTL,
        ]);
    }

    public function storeVerify(Request $request, PasskeyService $passkeys): JsonResponse
    {
        $request->validate([
            'challenge_token' => ['required', 'string'],
            'client_data' => ['required', 'string'],
            'attestation_object' => ['required', 'string'],
            'name' => ['nullable', 'string', 'max:100'],
        ]);

        $resolved = $passkeys->resolveToken($request->input('challenge_token'), $passkeys->purposeRegister());
        if (! $resolved || $resolved['user']->isNot($request->user())) {
            return $this->error('That enrolment session expired. Try again.', [], 401);
        }

        $user = $resolved['user'];

        try {
            $data = $passkeys->verifyCreation(
                $resolved['challenge'],
                PasskeyService::fromBase64Url($request->input('client_data')),
                PasskeyService::fromBase64Url($request->input('attestation_object')),
            );
        } catch (WebAuthnException) {
            return $this->error('That passkey could not be registered. Try again.', [], 422);
        }

        $credentialId = PasskeyService::toBase64Url($data->credentialId);

        if ($user->passkeys()->where('credential_id', $credentialId)->exists()) {
            return $this->error('That passkey is already registered.', [], 409);
        }

        $credential = $user->passkeys()->create([
            'credential_id' => $credentialId,
            'public_key' => $data->credentialPublicKey,
            'counter' => $data->signatureCounter ?? 0,
            'name' => $request->input('name') ?: 'Passkey',
            'aaguid' => self::aaguid($data->AAGUID ?? null),
        ]);

        AuditLogService::log($user, 'auth.passkey.enabled', $credential);

        return $this->success($credential, 'Passkey added.');
    }

    public function destroy(Request $request, WebauthnCredential $passkey): JsonResponse
    {
        if ($passkey->user_id !== $request->user()->getKey()) {
            abort(403);
        }

        $passkey->delete();

        AuditLogService::log($request->user(), 'user.passkey_deleted', $request->user());

        return $this->success(null, 'Passkey removed.');
    }

    /**
     * The authenticator model ID comes as 16 raw bytes. Stored as hex: MySQL
     * rejects raw bytes in a text column ("Incorrect string value"), which
     * made every passkey registration fail with a 500 (SQLite accepted them).
     */
    private static function aaguid(?string $raw): ?string
    {
        return $raw === null || $raw === '' ? null : bin2hex($raw);
    }
}
