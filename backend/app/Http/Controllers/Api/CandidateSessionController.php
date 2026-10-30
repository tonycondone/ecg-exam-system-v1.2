<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsureCandidateSession;
use App\Models\Candidate;
use App\Models\QuizInvitation;
use App\Services\AuditLogService;
use App\Services\QuizMarker;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Candidates sign in to a quiz with their email and the access code they
 * were emailed. They are not users: the session only holds which invitation
 * they signed in to, plus a token matched against the invitation, so signing
 * in on another computer (after a power cut) signs the first one out.
 *
 * The code works while the quiz is open: to sit it, and after submitting to
 * see the result again. Someone already sitting it can also sign back in
 * after the closing time to finish. Five wrong codes in a row block sign-in
 * until the moderator sends a new code.
 */
class CandidateSessionController extends Controller
{
    private const WRONG = 'The email or access code is not right. Check the email with your code and try again.';

    private const BLOCKED = 'Too many wrong codes. Ask the exam moderator to send you a new code.';

    public function signIn(Request $request, QuizMarker $marker): JsonResponse
    {
        // The candidate session lives in the browser's cookie session (Sanctum
        // stateful requests from the site); other clients can't hold one.
        if (! $request->hasSession()) {
            return $this->error('Open the quiz sign-in page in the browser.', [], 400);
        }

        $data = $request->validate([
            'email' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'max:20'],
        ], [
            'email.required' => 'Enter your email.',
            'code.required' => 'Enter the access code from your email.',
        ]);

        $email = mb_strtolower(trim($data['email']));
        $code = self::normaliseCode($data['code']);

        $invitations = Candidate::where('email', $email)->first()
            ?->invitations()->with(['quiz.jobRole', 'quiz.questionSet', 'candidate', 'attempt'])->whereNotNull('access_code_hash')->get()
            ?? new Collection;

        if ($invitations->isEmpty()) {
            // Same work as a real check, so a wrong email takes as long as a wrong code.
            Hash::check($code, '$2y$12$' . str_repeat('a', 53));

            throw ValidationException::withMessages(['code' => self::WRONG]);
        }

        $match = $invitations->first(fn (QuizInvitation $i) => Hash::check($code, $i->access_code_hash));

        if ($match === null || $match->isBlocked()) {
            $this->countWrongCode($invitations);
            $blocked = $invitations->contains(fn (QuizInvitation $i) => $i->quiz->status() !== 'closed' && $i->isBlocked());

            throw ValidationException::withMessages(['code' => $blocked ? self::BLOCKED : self::WRONG]);
        }

        $quiz = $match->quiz;
        // Their time may have run out while they were away: mark it first, so
        // they see their result.
        if ($match->attempt !== null && $marker->submitIfExpired($match->attempt)) {
            $match->load('attempt');
        }
        $submitted = $match->attempt?->submitted_at !== null;

        $refusal = match (true) {
            $quiz->status() === 'scheduled' => 'This quiz opens on ' . $quiz->opens_at->format('l j F \a\t H:i') . '. Sign in again then.',
            // After submitting, the code shows the result while the quiz is open.
            $submitted && $quiz->status() === 'closed' => 'This quiz has closed, so your result can no longer be viewed here.',
            // Closing stops new starts; someone already in it can sign back in to finish.
            $quiz->status() === 'closed' && $match->attempt === null => 'This quiz closed on ' . $quiz->closes_at->format('l j F \a\t H:i') . '.',
            default => null,
        };
        if ($refusal !== null) {
            throw ValidationException::withMessages(['code' => $refusal]);
        }

        $token = Str::random(60);
        $match->resetFailedCodeAttempts();
        $match->forceFill([
            'session_token_hash' => hash('sha256', $token),
            'last_signed_in_at' => now(),
        ])->save();

        AuditLogService::log(null, 'quiz.candidate_signed_in', $match, null, [
            'candidate_email' => $match->candidate->email,
            'quiz_title' => $match->quiz->title,
        ]);

        $request->session()->regenerate();
        $request->session()->put(EnsureCandidateSession::KEY, ['invitation' => $match->id, 'token' => $token]);

        return $this->success($this->present($match), "Welcome, {$match->candidate->name}.");
    }

    public function show(Request $request, QuizMarker $marker): JsonResponse
    {
        /** @var QuizInvitation $invitation */
        $invitation = $request->attributes->get('quiz_invitation');
        if ($invitation->attempt !== null) {
            $marker->submitIfExpired($invitation->attempt);
        }

        return $this->success($this->present($invitation->load(['quiz.jobRole', 'quiz.questionSet', 'candidate', 'attempt'])));
    }

    public function signOut(Request $request): JsonResponse
    {
        /** @var QuizInvitation $invitation */
        $invitation = $request->attributes->get('quiz_invitation');
        AuditLogService::log(null, 'quiz.candidate_signed_out', $invitation, null, [
            'candidate_email' => $invitation->candidate->email,
            'quiz_title' => $invitation->quiz->title,
        ]);

        $invitation->forceFill(['session_token_hash' => null])->save();
        $request->session()->forget(EnsureCandidateSession::KEY);

        return $this->success(null, 'Signed out.');
    }

    /**
     * Normalise the access code: format as XXXX-XXXX.
     * Codes are always 8 alphanumeric characters; this ensures consistent
     * formatting whether the user types with or without a hyphen.
     * Throws validation error if the code is not exactly 8 alphanumeric chars.
     */
    public static function normaliseCode(string $typed): string
    {
        $plain = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $typed));

        if (strlen($plain) !== QuizInvitation::CODE_LENGTH) {
            throw ValidationException::withMessages([
                'code' => 'Access code must be exactly ' . QuizInvitation::CODE_LENGTH . ' characters (e.g. ' . QuizInvitation::ACCESS_CODE_EXAMPLE . ').',
            ]);
        }

        return substr($plain, 0, 4) . '-' . substr($plain, 4);
    }

    /**
     * A wrong code counts against each of the candidate's quizzes that hasn't
     * closed; the fifth in a row blocks sign-in until a new code is sent.
     *
     * @param Collection<int, QuizInvitation> $invitations
     */
    private function countWrongCode(Collection $invitations): void
    {
        foreach ($invitations as $invitation) {
            if ($invitation->quiz->status() === 'closed' || $invitation->isBlocked()) {
                continue;
            }
            $attempts = $invitation->registerFailedCodeAttempt();
            $blockedNow = $attempts >= QuizInvitation::MAX_CODE_ATTEMPTS;

            AuditLogService::log(null, 'quiz.candidate_code_wrong', $invitation, null, [
                'candidate_email' => $invitation->candidate->email,
                'quiz_title' => $invitation->quiz->title,
                'failed_code_attempts' => $attempts,
                'blocked' => $blockedNow,
            ]);

            $invitation->forceFill([
                'blocked_until' => $blockedNow ? $invitation->quiz->closes_at : null,
            ])->save();
        }
    }

    /**
     * What the candidate sees before and around the quiz. No questions here.
     */
    private function present(QuizInvitation $invitation): array
    {
        $quiz = $invitation->quiz;
        $attempt = $invitation->attempt;

        return [
            'candidate' => ['name' => $invitation->candidate->name, 'email' => $invitation->candidate->email],
            'quiz' => [
                'title' => $quiz->title,
                'job_role' => $quiz->jobRole?->name,
                'instructions' => $quiz->instructions,
                'opens_at' => $quiz->opens_at,
                'closes_at' => $quiz->closes_at,
                'duration_minutes' => $quiz->duration_minutes,
                'question_count' => $quiz->questionCount(),
                'pass_mark_percent' => $quiz->pass_mark_percent,
                'status' => $quiz->status(),
            ],
            'attempt' => [
                'state' => match (true) {
                    $attempt === null => 'not_started',
                    $attempt->submitted_at !== null => 'submitted',
                    default => 'in_progress',
                },
                'deadline_at' => $attempt?->deadline_at,
            ],
            'result' => $attempt === null ? null : CandidateAttemptController::result($attempt),
        ];
    }

}
