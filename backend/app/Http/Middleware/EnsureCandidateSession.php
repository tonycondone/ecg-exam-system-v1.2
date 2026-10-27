<?php

namespace App\Http\Middleware;

use App\Models\QuizInvitation;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Candidate routes: the session must name an invitation and hold the token
 * last issued for it. A sign-in on another device replaces the token, so this
 * device gets a 401 with code "signed_in_elsewhere".
 *
 * The invitation is put on the request as the "quiz_invitation" attribute.
 */
class EnsureCandidateSession
{
    public const KEY = 'quiz_candidate';

    public function handle(Request $request, Closure $next): Response
    {
        $session = $request->hasSession() ? $request->session()->get(self::KEY) : null;
        $invitation = is_array($session) ? QuizInvitation::find($session['invitation'] ?? null) : null;

        if ($invitation === null) {
            return $this->refuse('Sign in with your email and access code.', 'signed_out');
        }

        $token = (string) ($session['token'] ?? '');
        if ($invitation->session_token_hash === null || ! hash_equals($invitation->session_token_hash, hash('sha256', $token))) {
            $request->session()->forget(self::KEY);

            return $invitation->session_token_hash === null
                ? $this->refuse('Sign in with your email and access code.', 'signed_out')
                : $this->refuse('You signed in on another computer, so you were signed out here. Sign in again to continue on this one.', 'signed_in_elsewhere');
        }

        $request->attributes->set('quiz_invitation', $invitation);

        return $next($request);
    }

    private function refuse(string $message, string $code): Response
    {
        return response()->json(['success' => false, 'message' => $message, 'code' => $code, 'errors' => []], 401);
    }
}
