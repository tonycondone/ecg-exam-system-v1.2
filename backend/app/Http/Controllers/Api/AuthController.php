<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsureSessionIsCurrent;
use App\Http\Requests\LoginRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\TwoFactorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Laravel\Sanctum\PersonalAccessToken;

class AuthController extends Controller
{
    private const LOCKED_MESSAGE = 'Account locked after too many failed login attempts. Contact your IT administrator.';

    private const CHALLENGE_EXPIRED_MESSAGE = 'Your sign-in session expired. Please sign in again.';

    /**
     * Authenticate the user into the `web` session guard on successful
     * credential check.
     *
     * The frontend is a first-party SPA using Sanctum's *stateful* (cookie
     * session) mode, not bearer tokens: it calls `GET /sanctum/csrf-cookie`
     * before this request and relies on `statefulApi()` (see
     * bootstrap/app.php) to authenticate subsequent requests via the
     * session cookie. We must therefore call `Auth::login()` and
     * regenerate the session here - issuing a Sanctum personal access
     * token instead (as a mobile/third-party client would need) would
     * leave the session guard unauthenticated and every following request
     * would 401 despite a "successful" login response.
     *
     * With two-factor authentication enabled (default, all accounts) a
     * correct password does NOT sign the user in: it returns a short-lived
     * challenge, and the session/token is only created by twoFactorVerify()
     * once the authenticator code checks out.
     *
     * Brute-force protection is two-layered:
     *  - the `login` rate limiter on the route (LOGIN_THROTTLE per minute,
     *    keyed on email + IP), and
     *  - per-account lockout: LOGIN_MAX_ATTEMPTS consecutive failures from
     *    any IP lock the account (HTTP 423) until an it-admin unlocks it.
     */
    public function login(LoginRequest $request, TwoFactorService $twoFactor): JsonResponse
    {
        $email = $request->validated('email');
        $user = User::where('email', $email)->first();

        // A locked account is refused before the password is even checked,
        // so a correct password cannot be used to probe or bypass the lock.
        if ($user && $user->isLocked()) {
            AuditLogService::logFailedLogin($user, 'account_locked', $email);

            return $this->error(self::LOCKED_MESSAGE, [], 423);
        }

        // Always run exactly one bcrypt check. For an unknown email we check
        // against a dummy hash of the same cost, so the response takes as long
        // as for a real account and timing cannot reveal which emails exist.
        $passwordMatches = Hash::check(
            $request->validated('password'),
            $user?->password ?? $this->dummyPasswordHash(),
        );

        if (! $user || ! $passwordMatches) {
            // Count the failure against the account regardless of the
            // caller's IP; the third consecutive failure locks it.
            $lockedNow = $user?->registerFailedLogin() ?? false;

            AuditLogService::logFailedLogin($user, 'invalid_credentials', $email);

            if ($lockedNow) {
                AuditLogService::log($user, 'auth.account.locked', $user, null, [
                    'failed_login_attempts' => $user->failed_login_attempts,
                ]);

                return $this->error(self::LOCKED_MESSAGE, [], 423);
            }

            return $this->error('Invalid credentials.', [], 401);
        }

        // Only reveal that an account is inactive once the caller has proven
        // they know its password; otherwise "inactive" would leak to anyone
        // who merely guesses an email address.
        if ($user->status !== 'active') {
            AuditLogService::logFailedLogin($user, 'account_inactive', $email);

            return $this->error('Account is inactive.', [], 403);
        }

        // Password is correct, but with 2FA on that only earns a short-lived
        // challenge: no session is started and no token is issued until a
        // valid authenticator code is verified (twoFactorVerify). The
        // failed-attempt count is deliberately NOT reset here - otherwise
        // someone holding the password could alternate re-logins and code
        // guesses forever without ever reaching the lockout.
        if ($twoFactor->isRequired()) {
            return $this->success([
                'two_factor_required' => true,
                'setup_required' => ! $user->hasTwoFactorEnabled(),
                // Lets the sign-in screen offer a passkey instead of the code.
                'passkey_available' => $user->passkeys()->exists(),
                'challenge_token' => $twoFactor->issueChallenge($user),
                'expires_in' => $twoFactor->challengeTtl(),
            ], 'Enter the code from your authenticator app.');
        }

        return $this->completeLogin($request, $user);
    }

    /**
     * First-time 2FA enrolment: returns the QR code to scan with Microsoft
     * Authenticator. Requires a valid login challenge (i.e. the correct
     * password a moment ago) and is refused once 2FA is already set up -
     * re-enrolling a lost phone needs an it-admin "Reset 2FA".
     */
    public function twoFactorSetup(Request $request, TwoFactorService $twoFactor): JsonResponse
    {
        $request->validate(['challenge_token' => ['required', 'string']]);

        $user = $twoFactor->userFromChallenge($request->input('challenge_token'));
        if (! $user) {
            return $this->error(self::CHALLENGE_EXPIRED_MESSAGE, [], 401);
        }
        if ($user->isLocked()) {
            return $this->error(self::LOCKED_MESSAGE, [], 423);
        }
        if ($user->hasTwoFactorEnabled()) {
            return $this->error(
                'Two-factor authentication is already set up. Contact your IT administrator to reset it.',
                [],
                409,
            );
        }

        $secret = $twoFactor->pendingSecret($user);
        $otpauthUrl = $twoFactor->otpauthUrl($user, $secret);

        return $this->success([
            'qr_code' => $twoFactor->qrCodeDataUri($otpauthUrl),
            // For typing into the app if the QR code cannot be scanned.
            'secret' => $secret,
            'account' => $user->email,
            'issuer' => config('app.name'),
        ]);
    }

    /**
     * Second login step: verify the 6-digit authenticator code against the
     * challenge. Only now is the session started / API token created.
     * Wrong codes count towards the same per-account lockout as wrong
     * passwords, so a code cannot be brute-forced.
     */
    public function twoFactorVerify(Request $request, TwoFactorService $twoFactor): JsonResponse
    {
        $request->validate([
            'challenge_token' => ['required', 'string'],
            'code' => ['required', 'string'],
        ]);

        $user = $twoFactor->userFromChallenge($request->input('challenge_token'));
        if (! $user) {
            return $this->error(self::CHALLENGE_EXPIRED_MESSAGE, [], 401);
        }
        if ($user->isLocked()) {
            AuditLogService::logFailedLogin($user, 'account_locked', $user->email);

            return $this->error(self::LOCKED_MESSAGE, [], 423);
        }
        if ($user->two_factor_secret === null) {
            return $this->error('Set up your authenticator app first.', [], 422);
        }

        $code = preg_replace('/\s+/', '', (string) $request->input('code'));

        if (! $twoFactor->verify($user, $code)) {
            $lockedNow = $user->registerFailedLogin();
            AuditLogService::logFailedLogin($user, 'invalid_two_factor_code', $user->email);

            if ($lockedNow) {
                AuditLogService::log($user, 'auth.account.locked', $user, null, [
                    'failed_login_attempts' => $user->failed_login_attempts,
                ]);

                return $this->error(self::LOCKED_MESSAGE, [], 423);
            }

            // Standard error envelope plus attempts_left, so the sign-in
            // screen can warn how close the account is to locking.
            return response()->json([
                'success' => false,
                'message' => 'The given data was invalid.',
                'errors' => ['code' => ['That code is incorrect or has expired. Enter the current code from your app.']],
                'attempts_left' => max(0, (int) config('app.login_max_attempts', 3) - $user->failed_login_attempts),
            ], 422);
        }

        if (! $user->hasTwoFactorEnabled()) {
            // First valid code proves the app is set up correctly.
            $user->forceFill(['two_factor_confirmed_at' => now()])->save();
            AuditLogService::log($user, 'auth.two_factor.enabled', $user);
        }

        return $this->completeLogin($request, $user);
    }

    /**
     * Final step of a successful sign-in: start the SPA session or issue an
     * API token. Reached only after password (and, when enabled, 2FA)
     * verification.
     */
    public function completeLogin(Request $request, User $user): JsonResponse
    {

        // Fully signed in: the consecutive-failure count starts over.
        if ($user->failed_login_attempts > 0) {
            $user->clearFailedLogins();
        }

        $payload = ['user' => new UserResource($user)];

        if ($request->hasSession()) {
            // First-party SPA (stateful Sanctum): cookie session login.
            Auth::guard('web')->login($user);
            $request->session()->regenerate();
            // Stamp the session so a later password/authenticator reset ends it.
            $request->session()->put(EnsureSessionIsCurrent::KEY, (int) $user->session_version);
        } else {
            // Non-stateful client (no session middleware applied because
            // the request did not originate from a SANCTUM_STATEFUL_DOMAINS
            // origin): issue a personal access token instead.
            $payload['token'] = $user->createToken('api')->plainTextToken;
        }

        AuditLogService::log($user, 'auth.login', $user);

        return $this->success($payload, 'Logged in successfully.');
    }

    /**
     * A bcrypt hash of a random string at the currently configured cost,
     * generated once and cached (keyed by cost so it follows BCRYPT_ROUNDS).
     * Only ever compared against, never matched: nobody knows its input.
     */
    private function dummyPasswordHash(): string
    {
        $rounds = (int) config('hashing.bcrypt.rounds', 12);

        return Cache::rememberForever(
            "auth.dummy_password_hash.{$rounds}",
            fn () => Hash::make(Str::random(64)),
        );
    }

    /**
     * Replace a temporary password (set by an it-admin on account creation
     * or reset) with one only the user knows. This is the ONLY way a user
     * can change their own password, and only while must_change_password is
     * set: outside that window password changes go through an it-admin.
     */
    public function changePassword(Request $request): JsonResponse
    {
        $user = $request->user();

        if (! $user->must_change_password) {
            return $this->error(
                'Password changes must be requested from your IT administrator.',
                [],
                403,
            );
        }

        $data = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'confirmed', Password::defaults(), 'different:current_password'],
        ]);

        if (! Hash::check($data['current_password'], $user->password)) {
            return $this->error(
                'The given data was invalid.',
                ['current_password' => ['The temporary password is incorrect.']],
                422,
            );
        }

        $user->forceFill([
            'password' => $data['password'],
            'must_change_password' => false,
        ])->save();

        // Anything else still signed in with the temporary password is
        // logged out; the current session/token stays valid.
        $currentToken = $user->currentAccessToken();
        $user->tokens()
            ->when($currentToken instanceof PersonalAccessToken, fn ($q) => $q->whereKeyNot($currentToken->getKey()))
            ->delete();

        // Every other session (on any session store) is signed out by the
        // bumped version; this one is re-stamped with it so it carries on.
        $version = $user->bumpSessionVersion();
        if ($request->hasSession()) {
            $request->session()->regenerate();
            $request->session()->put(EnsureSessionIsCurrent::KEY, $version);
        }

        AuditLogService::log($user, 'auth.password_changed', $user);

        return $this->success(new UserResource($user), 'Password changed.');
    }

    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();

        $token = $user->currentAccessToken();
        if ($token instanceof PersonalAccessToken) {
            $token->delete();
        }

        if ($request->hasSession()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        AuditLogService::log($user, 'auth.logout', $user);

        return $this->success(null, 'Logged out successfully.');
    }

    public function me(Request $request): JsonResponse
    {
        return $this->success(new UserResource($request->user()->load('directorate')));
    }
}
