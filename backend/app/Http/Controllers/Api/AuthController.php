<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\LoginRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\AuditLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\PersonalAccessToken;

class AuthController extends Controller
{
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
     * Rate limited via `throttle:5,1` on the route (5 attempts/minute) to
     * slow down credential stuffing / brute force attempts.
     */
    public function login(LoginRequest $request): JsonResponse
    {
        $user = User::where('email', $request->validated('email'))->first();

        $failed = false;

        if (! $user || ! Hash::check($request->validated('password'), $user->password)) {
            $failed = true;
        } elseif ($user->status !== 'active') {
            $failed = true;
        }

        if ($failed) {
            // Record a failed login: password mismatch OR account inactive.
            // No audit row for the successful-login path below reproduces
            // this, so it needs its own event.
            AuditLogService::log(
                $user,
                'auth.login.failed',
                'auth',
                null,
                [
                    'email' => $request->validated('email') ?? null,
                    'reason' => $user && $user->status !== 'active'
                        ? 'account_inactive'
                        : 'invalid_credentials',
                ],
            );

            return $this->error($user && $user->status !== 'active'
                ? 'Account is inactive.'
                : 'Invalid credentials.',
                [],
                $user && $user->status !== 'active' ? 403 : 401,
            );
        }

        $payload = ['user' => new UserResource($user)];

        if ($request->hasSession()) {
            // First-party SPA (stateful Sanctum): cookie session login.
            Auth::guard('web')->login($user);
            $request->session()->regenerate();
        } else {
            // Non-stateful client (no session middleware applied because
            // the request did not originate from a SANCTUM_STATEFUL_DOMAINS
            // origin): issue a personal access token instead.
            $payload['token'] = $user->createToken('api')->plainTextToken;
        }

        AuditLogService::log($user, 'auth.login', $user);

        return $this->success($payload, 'Logged in successfully.');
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
