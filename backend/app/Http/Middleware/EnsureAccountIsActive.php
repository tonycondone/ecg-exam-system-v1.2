<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

/**
 * Runs after `auth:sanctum` on every protected route. Account status and
 * lockout are otherwise only checked at login, so without this a user who is
 * deactivated or locked mid-session (or holds a bearer token) would keep full
 * access until the session expired. Here the session/token is ended on the
 * spot and the client gets a 401, which the SPA treats as "back to login".
 */
class EnsureAccountIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && ($user->status !== 'active' || $user->isLocked())) {
            $token = $user->currentAccessToken();
            if ($token instanceof PersonalAccessToken) {
                $token->delete();
            }

            if ($request->hasSession()) {
                Auth::guard('web')->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }

            return response()->json([
                'success' => false,
                'message' => $user->isLocked()
                    ? 'Account locked. Contact your IT administrator.'
                    : 'Account is inactive.',
                'errors' => [],
            ], 401);
        }

        return $next($request);
    }
}
