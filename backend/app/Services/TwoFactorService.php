<?php

namespace App\Services;

use App\Models\User;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use JsonException;
use PragmaRX\Google2FA\Google2FA;

/**
 * TOTP two-factor authentication (RFC 6238: 6 digits, 30 s, SHA-1), which
 * is what Microsoft Authenticator, Google Authenticator, Authy etc. use.
 *
 * Login is two-step: a correct password only yields a short-lived, encrypted
 * "challenge" token - no session or API token exists until a valid code is
 * verified against that challenge (see AuthController).
 */
class TwoFactorService
{
    private const CHALLENGE_PURPOSE = 'login-2fa';

    public function __construct(private readonly Google2FA $google2fa) {}

    public function isRequired(): bool
    {
        return (bool) config('auth.two_factor.enabled', true);
    }

    /**
     * Opaque token proving the password step succeeded for this user. It is
     * encrypted + authenticated with APP_KEY, so it cannot be forged or
     * altered, and it expires after `auth.two_factor.challenge_ttl` seconds.
     */
    public function issueChallenge(User $user): string
    {
        return Crypt::encryptString(json_encode([
            'purpose' => self::CHALLENGE_PURPOSE,
            'user_id' => $user->getKey(),
            'expires_at' => now()->addSeconds($this->challengeTtl())->getTimestamp(),
            'nonce' => Str::random(16),
        ]));
    }

    /**
     * Resolve a challenge back to its user, or null if it is invalid,
     * expired, or the account can no longer sign in.
     */
    public function userFromChallenge(?string $challenge): ?User
    {
        if (! $challenge) {
            return null;
        }

        try {
            $payload = json_decode(Crypt::decryptString($challenge), true, flags: JSON_THROW_ON_ERROR);
        } catch (DecryptException|JsonException) {
            return null;
        }

        if (($payload['purpose'] ?? null) !== self::CHALLENGE_PURPOSE
            || ($payload['expires_at'] ?? 0) < now()->getTimestamp()) {
            return null;
        }

        $user = User::find($payload['user_id'] ?? null);

        return $user && $user->status === 'active' ? $user : null;
    }

    public function challengeTtl(): int
    {
        return (int) config('auth.two_factor.challenge_ttl', 300);
    }

    /**
     * Secret for first-time setup. Re-uses an unconfirmed secret so reloading
     * the setup screen shows the same QR code the user may already have
     * scanned. Never called for a user whose 2FA is already confirmed.
     */
    public function pendingSecret(User $user): string
    {
        if ($user->two_factor_secret === null) {
            $user->forceFill([
                'two_factor_secret' => $this->google2fa->generateSecretKey(32),
                'two_factor_confirmed_at' => null,
                'two_factor_last_used_step' => null,
            ])->save();
        }

        return $user->two_factor_secret;
    }

    public function otpauthUrl(User $user, string $secret): string
    {
        return $this->google2fa->getQRCodeUrl(config('app.name'), $user->email, $secret);
    }

    /**
     * QR code as a base64 SVG data URI (CSP img-src allows data:).
     */
    public function qrCodeDataUri(string $otpauthUrl): string
    {
        $svg = (new Writer(new ImageRenderer(new RendererStyle(220, 1), new SvgImageBackEnd)))
            ->writeString($otpauthUrl);

        return 'data:image/svg+xml;base64,' . base64_encode($svg);
    }

    /**
     * Check a 6-digit code (allowing one 30 s step of clock drift either way)
     * and refuse any code from a time-step that was already used, so a code
     * seen over someone's shoulder cannot be replayed.
     */
    public function verify(User $user, string $code): bool
    {
        if ($user->two_factor_secret === null || ! preg_match('/^\d{6}$/', $code)) {
            return false;
        }

        $step = $this->google2fa->verifyKeyNewer(
            $user->two_factor_secret,
            $code,
            $user->two_factor_last_used_step ?? 0,
            1,
        );

        if ($step === false) {
            return false;
        }

        $user->forceFill(['two_factor_last_used_step' => $step])->save();

        return true;
    }
}
