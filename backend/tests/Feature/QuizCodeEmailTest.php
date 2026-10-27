<?php

namespace Tests\Feature;

use App\Mail\QuizAccessCodeMail;
use App\Models\Candidate;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\QuizInvitation;
use App\Models\User;
use App\Support\MailFailure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Tests\TestCase;

/**
 * Quizzes (phase 2b): access codes made and emailed per candidate; only the
 * hash is kept, and a failed email is recorded so it can be resent.
 */
class QuizCodeEmailTest extends TestCase
{
    use RefreshDatabase;

    private Quiz $quiz;

    private User $moderator;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.frontend_url' => 'https://exam.example.test', 'queue.default' => 'sync']);
        $this->quiz = Quiz::factory()->create(['title' => 'Lineman recruitment', 'duration_minutes' => 90, 'instructions' => 'Bring your staff ID.']);
        $this->moderator = User::factory()->moderator()->create(['directorate_id' => $this->quiz->directorate_id]);
    }

    private function invite(string $email, string $status = QuizInvitation::EMAIL_NOT_SENT): QuizInvitation
    {
        return QuizInvitation::forceCreate([
            'quiz_id' => $this->quiz->id,
            'candidate_id' => Candidate::factory()->create(['email' => $email, 'name' => ucfirst(strtok($email, '@'))])->id,
            'email_status' => $status,
            'imported_by' => $this->moderator->id,
        ]);
    }

    private function sendCodes(?User $user = null)
    {
        return $this->actingAs($user ?? $this->moderator)->postJson("/api/v1/quizzes/{$this->quiz->id}/candidates/send-codes");
    }

    public function test_sends_each_candidate_their_own_code_and_keeps_only_its_hash(): void
    {
        Mail::fake();
        $ama = $this->invite('ama@example.com');
        $kofi = $this->invite('kofi@example.com');

        $this->sendCodes()->assertOk()->assertJsonPath('data.queued', 2)->assertJsonPath('message', 'Sending 2 codes.');

        Mail::assertSent(QuizAccessCodeMail::class, 2);
        $codes = [];
        foreach ([$ama, $kofi] as $invitation) {
            Mail::assertSent(QuizAccessCodeMail::class, function (QuizAccessCodeMail $mail) use ($invitation, &$codes) {
                if (! $mail->hasTo($invitation->candidate->email)) {
                    return false;
                }
                $codes[] = $mail->code;
                $this->assertMatchesRegularExpression('/^[A-HJKMNP-Z2-9]{4}-[A-HJKMNP-Z2-9]{4}$/', $mail->code);
                $this->assertTrue(Hash::check($mail->code, $invitation->fresh()->access_code_hash));

                return true;
            });

            $invitation->refresh();
            $this->assertSame(QuizInvitation::EMAIL_SENT, $invitation->email_status);
            $this->assertNotNull($invitation->email_sent_at);
            $this->assertStringNotContainsString($codes[array_key_last($codes)], (string) $invitation->access_code_hash);
        }
        $this->assertNotSame($codes[0], $codes[1]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'quiz.codes_sent']);
    }

    public function test_the_email_says_how_to_sign_in(): void
    {
        $invitation = $this->invite('ama@example.com');
        $invitation->load('quiz.jobRole', 'candidate');
        $html = (new QuizAccessCodeMail($invitation, 'K7PM-Q2XD'))->render();

        $this->assertStringContainsString('K7PM-Q2XD', $html);
        $this->assertStringContainsString('https://exam.example.test/quiz', $html);
        $this->assertStringContainsString('ama@example.com', $html);
        $this->assertStringContainsString('1 hour 30 minutes', $html);
        $this->assertStringContainsString('Bring your staff ID.', $html);
        $this->assertStringContainsString($this->quiz->opens_at->format('l j F Y, H:i'), $html);
    }

    public function test_only_pending_and_failed_candidates_are_sent_a_code(): void
    {
        Mail::fake();
        $this->invite('new@example.com');
        $this->invite('failed@example.com', QuizInvitation::EMAIL_FAILED);
        $this->invite('done@example.com', QuizInvitation::EMAIL_SENT);
        $started = $this->invite('started@example.com');
        QuizAttempt::forceCreate(['quiz_invitation_id' => $started->id, 'started_at' => now(), 'deadline_at' => now()->addHour()]);

        $this->actingAs($this->moderator)->getJson("/api/v1/quizzes/{$this->quiz->id}")
            ->assertJsonPath('data.codes_to_send', 2)
            ->assertJsonPath('data.codes_sending', 0);

        $this->sendCodes()->assertOk()->assertJsonPath('data.queued', 2);
        Mail::assertSent(QuizAccessCodeMail::class, fn ($mail) => $mail->hasTo('new@example.com'));
        Mail::assertSent(QuizAccessCodeMail::class, fn ($mail) => $mail->hasTo('failed@example.com'));
        Mail::assertSent(QuizAccessCodeMail::class, 2);

        $this->sendCodes()->assertUnprocessable()
            ->assertJsonPath('message', 'Every candidate on this quiz has already been sent a code.');
    }

    public function test_a_failed_email_is_recorded_with_the_reason(): void
    {
        $invitation = $this->invite('ama@example.com');
        config(['mail.mailers.smtp.password' => 'secret-pass']);
        Mail::shouldReceive('to')->andThrow(new RuntimeException("Expected response code 250 but got 421: Sandbox subdomains are for test purposes only (secret-pass)\n"));

        Log::spy();

        $this->sendCodes()->assertOk();

        $invitation->refresh();
        $this->assertSame(QuizInvitation::EMAIL_FAILED, $invitation->email_status);
        // A plain reason in the list; the server's own words (password masked) in the log.
        $this->assertSame(
            'Mailgun\'s test (sandbox) domain only sends to approved addresses. Add this address in Mailgun, or set up ECG\'s own mail domain.',
            $invitation->email_error,
        );
        $this->assertNull($invitation->access_code_hash);
        Log::shouldHaveReceived('warning')->withArgs(fn ($message, $context) => str_contains($context['error'], 'Sandbox subdomains')
            && str_contains($context['error'], '(***)') && ! str_contains($context['error'], 'secret-pass'));
    }

    public function test_common_mail_failures_get_plain_reasons(): void
    {
        $reason = fn (string $raw) => MailFailure::explain(new RuntimeException($raw));

        $this->assertStringStartsWith('The mail server refused the login', $reason('Expected response code "235" but got code "535", with message "535 Authentication failed"'));
        $this->assertStringStartsWith('Couldn\'t reach the mail server', $reason('Connection could not be established with host "smtp.mailgun.org:587"'));
        $this->assertStringStartsWith('The email address was refused', $reason('550 5.1.1 mailbox unavailable'));
        $this->assertStringStartsWith('The email couldn\'t be sent', $reason('Something unexpected'));
    }

    public function test_a_failed_resend_keeps_the_code_already_received(): void
    {
        $invitation = $this->invite('ama@example.com', QuizInvitation::EMAIL_SENT);
        $invitation->forceFill(['access_code_hash' => Hash::make('AAAA-BBBB')])->save();
        Mail::shouldReceive('to')->andThrow(new RuntimeException('Connection timed out'));

        $this->actingAs($this->moderator)
            ->postJson("/api/v1/quizzes/{$this->quiz->id}/candidates/{$invitation->id}/resend")
            ->assertOk();

        $invitation->refresh();
        $this->assertSame(QuizInvitation::EMAIL_FAILED, $invitation->email_status);
        $this->assertTrue(Hash::check('AAAA-BBBB', $invitation->access_code_hash));
    }

    public function test_resend_replaces_the_code_and_clears_wrong_tries(): void
    {
        Mail::fake();
        $invitation = $this->invite('ama@example.com', QuizInvitation::EMAIL_SENT);
        $invitation->forceFill(['access_code_hash' => Hash::make('AAAA-BBBB'), 'failed_code_attempts' => 5, 'blocked_until' => now()->addHour()])->save();

        $this->actingAs($this->moderator)
            ->postJson("/api/v1/quizzes/{$this->quiz->id}/candidates/{$invitation->id}/resend")
            ->assertOk()
            ->assertJsonPath('message', 'Sending a new code to Ama.');

        $invitation->refresh();
        $this->assertFalse(Hash::check('AAAA-BBBB', $invitation->access_code_hash));
        Mail::assertSent(QuizAccessCodeMail::class, fn ($mail) => Hash::check($mail->code, $invitation->access_code_hash));
        $this->assertSame(0, $invitation->failed_code_attempts);
        $this->assertNull($invitation->blocked_until);
        $this->assertDatabaseHas('audit_logs', ['action' => 'quiz.code_resent']);
    }

    public function test_no_code_for_someone_who_started_or_after_the_quiz_closed(): void
    {
        Mail::fake();
        $started = $this->invite('started@example.com', QuizInvitation::EMAIL_SENT);
        QuizAttempt::forceCreate(['quiz_invitation_id' => $started->id, 'started_at' => now(), 'deadline_at' => now()->addHour()]);

        $this->actingAs($this->moderator)
            ->postJson("/api/v1/quizzes/{$this->quiz->id}/candidates/{$started->id}/resend")
            ->assertUnprocessable();

        $this->invite('late@example.com');
        $this->quiz->update(['opens_at' => now()->subHours(3), 'closes_at' => now()->subHour()]);
        $this->sendCodes()->assertUnprocessable();

        Mail::assertNothingSent();
    }

    public function test_only_the_quizzes_own_moderators_send_codes(): void
    {
        Mail::fake();
        $invitation = $this->invite('ama@example.com');
        $other = User::factory()->moderator()->create();
        $examiner = User::factory()->examiner()->create(['directorate_id' => $this->quiz->directorate_id]);

        foreach ([$other, $examiner] as $user) {
            $this->sendCodes($user)->assertForbidden();
            $this->actingAs($user)->postJson("/api/v1/quizzes/{$this->quiz->id}/candidates/{$invitation->id}/resend")->assertForbidden();
        }
        Mail::assertNothingSent();
    }
}
