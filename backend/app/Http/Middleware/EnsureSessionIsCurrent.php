<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

/**
 * Signs out sessions that were started before the user's password or
 * authenticator was reset, on their very next request.
 *
 * Each session carries the user's session_version from when they signed in.
 * User::revokeAllAccess() bumps that number, so older sessions no longer
 * match. Unlike deleting rows from the `sessions` table, this works with any
 * session store (database locally, Redis in production). API tokens don't
 * need it: revokeAllAccess() deletes those directly.
 */
class EnsureSessionIsCurrent
{
    public const KEY = 'auth.session_version';

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || ! $request->hasSession() || $user->currentAccessToken() instanceof PersonalAccessToken) {
            return $next($request);
        }

        $session = $request->session();

        // A session started before this check existed: adopt the current number.
        if (! $session->has(self::KEY)) {
            $session->put(self::KEY, (int) $user->session_version);

            return $next($request);
        }

        if ((int) $session->get(self::KEY) !== (int) $user->session_version) {
            Auth::guard('web')->logout();
            $session->invalidate();
            $session->regenerateToken();

            return response()->json([
                'success' => false,
                'message' => 'You were signed out because your password or authenticator was reset. Sign in again.',
                'errors' => [],
            ], 401);
        }

        return $next($request);
    }
}
