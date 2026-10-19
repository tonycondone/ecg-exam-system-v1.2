<?php

namespace App\Http\Controllers\Concerns;

use App\Http\Middleware\EnsureSessionIsCurrent;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\AuditLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Final step of every successful sign-in, whichever credential proved it:
 * the password + authenticator-code flow (AuthController) and the passkey
 * assertion / enrolment flows (PasskeyController) all end here, so the
 * session-or-token behaviour lives in exactly one place.
 */
trait CompletesLogins
{
    /**
     * Final step of a successful sign-in: start the SPA session or issue an
     * API token. Reached only after password (and, when enabled, 2FA)
     * verification, or a verified passkey assertion.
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
}
