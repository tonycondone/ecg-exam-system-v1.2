<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureCandidateSession;
use App\Models\Candidate;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\QuizInvitation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Quizzes (phase 3): candidates sign in with their email and emailed code,
 * only while the quiz is open; five wrong codes block them until a new code
 * is sent; a sign-in elsewhere signs the first device out.
 */
class CandidateSignInTest extends TestCase
{
    use RefreshDatabase;

    /** Sanctum treats requests from the site as stateful (cookie session). */
    private const SPA = ['Referer' => 'http://localhost'];

    private Quiz $quiz;

    private QuizInvitation $invitation;

    protected function setUp(): void
    {
        parent::setUp();

        $this->quiz = Quiz::factory()->create([
            'title' => 'Lineman recruitment',
            'opens_at' => now()->subMinutes(10),
            'closes_at' => now()->addHours(2),
            'instructions' => 'Answer every question.',
        ]);
        $this->invitation = $this->invite('ama@example.com', 'K7PM-Q2XD');
    }

    private function invite(string $email, string $code, ?Quiz $quiz = null): QuizInvitation
    {
        $candidate = Candidate::where('email', $email)->first() ?? Candidate::factory()->create(['email' => $email, 'name' => 'Ama Mensah']);

        return QuizInvitation::forceCreate([
            'quiz_id' => ($quiz ?? $this->quiz)->id,
            'candidate_id' => $candidate->id,
            'access_code_hash' => Hash::make($code),
            'email_status' => QuizInvitation::EMAIL_SENT,
            'imported_by' => User::factory()->moderator()->create()->id,
        ]);
    }

    private function signIn(string $email = 'ama@example.com', string $code = 'K7PM-Q2XD')
    {
        return $this->postJson('/api/v1/candidate/sign-in', ['email' => $email, 'code' => $code], self::SPA);
    }

    public function test_signs_in_with_email_and_code_and_sees_the_quiz(): void
    {
        $this->signIn(' AMA@example.com ', 'k7pm q2xd')
            ->assertOk()
            ->assertJsonPath('message', 'Welcome, Ama Mensah.')
            ->assertJsonPath('data.candidate.name', 'Ama Mensah')
            ->assertJsonPath('data.quiz.title', 'Lineman recruitment')
            ->assertJsonPath('data.quiz.status', 'open')
            ->assertJsonPath('data.quiz.instructions', 'Answer every question.')
            ->assertJsonPath('data.attempt.state', 'not_started')
            ->assertJsonMissingPath('data.quiz.questions');

        $this->getJson('/api/v1/candidate/session', self::SPA)
            ->assertOk()
            ->assertJsonPath('data.candidate.email', 'ama@example.com');

        $this->assertNotNull($this->invitation->fresh()->last_signed_in_at);
    }

    public function test_wrong_code_or_unknown_email_get_the_same_answer(): void
    {
        $wrong = 'The email or access code is not right. Check the email with your code and try again.';

        $this->signIn('ama@example.com', 'AAAA-BBBB')->assertUnprocessable()->assertJsonPath('errors.code.0', $wrong);
        $this->signIn('nobody@example.com', 'K7PM-Q2XD')->assertUnprocessable()->assertJsonPath('errors.code.0', $wrong);
        $this->getJson('/api/v1/candidate/session', self::SPA)->assertUnauthorized();
    }

    public function test_five_wrong_codes_block_until_a_new_code_is_sent(): void
    {
        foreach (range(1, 4) as $try) {
            $this->signIn('ama@example.com', 'AAAA-BBBB')->assertUnprocessable();
        }
        $this->signIn('ama@example.com', 'AAAA-BBBB')
            ->assertJsonPath('errors.code.0', 'Too many wrong codes. Ask the exam moderator to send you a new code.');

        // Even the right code is refused now.
        $this->signIn()->assertUnprocessable()
            ->assertJsonPath('errors.code.0', 'Too many wrong codes. Ask the exam moderator to send you a new code.');
        $this->assertSame(5, $this->invitation->fresh()->failed_code_attempts);

        // A new code (as SendQuizAccessCode stores it) unblocks.
        $this->invitation->forceFill(['access_code_hash' => Hash::make('NEWC-ODE2'), 'failed_code_attempts' => 0, 'blocked_until' => null])->save();
        $this->signIn('ama@example.com', 'NEWC-ODE2')->assertOk();
    }

    public function test_a_right_code_resets_the_wrong_count(): void
    {
        $this->signIn('ama@example.com', 'AAAA-BBBB');
        $this->signIn('ama@example.com', 'AAAA-BBBB');
        $this->signIn()->assertOk();

        $this->assertSame(0, $this->invitation->fresh()->failed_code_attempts);
    }

    public function test_the_code_only_works_while_the_quiz_is_open(): void
    {
        $this->quiz->update(['opens_at' => now()->addDay()->setTime(9, 0), 'closes_at' => now()->addDay()->setTime(11, 0)]);
        $this->signIn()->assertUnprocessable()
            ->assertJsonPath('errors.code.0', 'This quiz opens on ' . $this->quiz->opens_at->format('l j F \a\t H:i') . '. Sign in again then.');

        $this->quiz->update(['opens_at' => now()->subHours(3), 'closes_at' => now()->subHour()]);
        $this->signIn()->assertUnprocessable()
            ->assertJsonPath('errors.code.0', 'This quiz closed on ' . $this->quiz->closes_at->format('l j F \a\t H:i') . '.');
    }

    public function test_after_submitting_the_code_shows_the_result_while_the_quiz_is_open(): void
    {
        QuizAttempt::forceCreate([
            'quiz_invitation_id' => $this->invitation->id,
            'started_at' => now()->subMinutes(30),
            'deadline_at' => now()->addMinutes(30),
            'submitted_at' => now(),
            'score' => 4,
            'max_score' => 5,
            'percent' => 80,
            'passed' => true,
        ]);

        // While the quiz is open, the code shows the result again.
        $this->signIn()->assertOk()
            ->assertJsonPath('data.attempt.state', 'submitted')
            ->assertJsonPath('data.result.score', 4)
            ->assertJsonPath('data.result.passed', true);

        // Once it has closed, no more.
        $this->flushSession();
        $this->quiz->update(['opens_at' => now()->subHours(3), 'closes_at' => now()->subMinute()]);
        $this->signIn()->assertUnprocessable()
            ->assertJsonPath('errors.code.0', 'This quiz has closed, so your result can no longer be viewed here.');
    }

    public function test_signing_in_after_the_time_ran_out_shows_the_marked_result(): void
    {
        QuizAttempt::forceCreate([
            'quiz_invitation_id' => $this->invitation->id,
            'started_at' => now()->subMinutes(40),
            'deadline_at' => now()->subMinutes(5), // ran out while they were away; not marked yet
        ]);

        $this->signIn()->assertOk()
            ->assertJsonPath('data.attempt.state', 'submitted')
            ->assertJsonPath('data.result.max_score', 0);
        $this->assertSame('time_up', $this->invitation->attempt()->first()->submitted_via);
    }

    public function test_signing_in_on_another_computer_signs_the_first_one_out(): void
    {
        $this->signIn()->assertOk();
        $first = session(EnsureCandidateSession::KEY);

        // A second computer: a fresh session signs in with the same code.
        $this->flushSession();
        $this->signIn()->assertOk();
        $this->getJson('/api/v1/candidate/session', self::SPA)->assertOk();

        // The first computer's session is no longer accepted.
        $this->flushSession();
        $this->withSession([EnsureCandidateSession::KEY => $first])
            ->getJson('/api/v1/candidate/session', self::SPA)
            ->assertUnauthorized()
            ->assertJsonPath('code', 'signed_in_elsewhere');
    }

    public function test_picks_the_quiz_whose_code_was_entered(): void
    {
        $other = Quiz::factory()->create(['title' => 'Meter reader test', 'opens_at' => now()->subMinutes(5), 'closes_at' => now()->addHour()]);
        $this->invite('ama@example.com', 'MTRR-2345', $other);

        $this->signIn('ama@example.com', 'MTRR-2345')->assertOk()->assertJsonPath('data.quiz.title', 'Meter reader test');
    }

    public function test_sign_out_ends_the_session(): void
    {
        $this->signIn()->assertOk();
        $this->postJson('/api/v1/candidate/sign-out', [], self::SPA)->assertOk();

        $this->getJson('/api/v1/candidate/session', self::SPA)->assertUnauthorized()->assertJsonPath('code', 'signed_out');
        $this->assertNull($this->invitation->fresh()->session_token_hash);
    }

    public function test_a_staff_session_is_not_a_candidate_session(): void
    {
        $this->actingAs(User::factory()->moderator()->create())
            ->getJson('/api/v1/candidate/session', self::SPA)
            ->assertUnauthorized();
    }
}
