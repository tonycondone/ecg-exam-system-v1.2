<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * While a user is still on a temporary password issued by an it-admin, only
 * the endpoints needed to replace it (GET /me, POST /me/password,
 * POST /logout) are allowed. Enforced server-side so the SPA redirect to the
 * change-password screen cannot be bypassed by calling the API directly.
 */
class EnsurePasswordIsChanged
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user?->must_change_password) {
            return response()->json([
                'success' => false,
                'message' => 'You must change your temporary password before continuing.',
                'code' => 'password_change_required',
                'errors' => [],
            ], 403);
        }

        return $next($request);
    }
}
