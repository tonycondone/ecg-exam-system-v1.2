<?php

namespace App\Jobs;

use App\Mail\QuizAccessCodeMail;
use App\Models\QuizInvitation;
use App\Support\AccessCode;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/**
 * Makes a new access code for one candidate and emails it.
 *
 * The new code replaces the stored one only once the email has gone, so a
 * failed resend never takes away a code the candidate already received. A
 * failure is recorded on the invitation (email_status "failed" with the
 * reason) rather than retried: the moderator sees it and can resend.
 */
class SendQuizAccessCode implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public int $invitationId) {}

    public function handle(): void
    {
        $invitation = QuizInvitation::with(['quiz.jobRole', 'candidate', 'attempt'])->find($this->invitationId);

        // Removed from the quiz, started, or the quiz closed since it was queued.
        if ($invitation === null) {
            return;
        }
        if ($invitation->attempt !== null || $invitation->quiz->status() === 'closed') {
            $this->record($invitation, $invitation->access_code_hash ? QuizInvitation::EMAIL_SENT : QuizInvitation::EMAIL_NOT_SENT, null);

            return;
        }

        $code = AccessCode::generate();

        try {
            Mail::to($invitation->candidate->email, $invitation->candidate->name)
                ->send(new QuizAccessCodeMail($invitation, $code));
        } catch (Throwable $e) {
            Log::warning('Quiz code email failed', ['invitation' => $invitation->id, 'error' => $e->getMessage()]);
            $this->record($invitation, QuizInvitation::EMAIL_FAILED, self::reason($e));

            return;
        }

        $invitation->forceFill([
            'access_code_hash' => Hash::make($code),
            'email_status' => QuizInvitation::EMAIL_SENT,
            'email_error' => null,
            'email_sent_at' => now(),
            // A new code starts with a clean slate of wrong tries.
            'failed_code_attempts' => 0,
            'blocked_until' => null,
        ])->save();
    }

    private function record(QuizInvitation $invitation, string $status, ?string $error): void
    {
        $invitation->forceFill(['email_status' => $status, 'email_error' => $error])->save();
    }

    /**
     * The mail server's reason, short enough to show in the list.
     */
    private static function reason(Throwable $e): string
    {
        $message = trim(preg_replace('/\s+/', ' ', $e->getMessage()));
        $password = (string) config('mail.mailers.smtp.password');
        if ($password !== '') {
            $message = str_replace($password, '***', $message);
        }

        return Str::limit($message !== '' ? $message : 'The email could not be sent.', 250);
    }
}
