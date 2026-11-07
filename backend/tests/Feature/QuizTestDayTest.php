<?php

namespace Tests\Feature;

use App\Models\Candidate;
use App\Models\GeneratedSetQuestion;
use App\Models\Question;
use App\Models\QuestionVersion;
use App\Models\Quiz;
use App\Models\QuizInvitation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * Quizzes (phase 7): what an invigilator does on the day - extra time, reopen,
 * a code shown on screen, a later closing time - and the live view.
 */
class QuizTestDayTest extends TestCase
{
    use RefreshDatabase;

    private const SPA = ['Referer' => 'http://localhost'];

    private Quiz $quiz;

    private QuizInvitation $invitation;

    private User $moderator;

    private User $invigilator;

    protected function setUp(): void
    {
        parent::setUp();

        $this->quiz = Quiz::factory()->create(['opens_at' => now()->subMinutes(10), 'closes_at' => now()->addHours(2), 'duration_minutes' => 30]);
        foreach ([1, 2] as $position) {
            $version = QuestionVersion::where('question_id', Question::factory()->approved()->create()->id)->firstOrFail();
            GeneratedSetQuestion::create([
                'generated_set_id' => $this->quiz->generated_set_id,
                'question_id' => $version->question_id,
                'question_version_id' => $version->id,
                'position' => $position,
            ]);
        }
        $this->moderator = User::factory()->moderator()->create(['directorate_id' => $this->quiz->directorate_id]);
        // Invigilators run quizzes in every directorate: this one has none.
        $this->invigilator = User::factory()->invigilator()->create();
        $this->invitation = QuizInvitation::forceCreate([
            'quiz_id' => $this->quiz->id,
            'candidate_id' => Candidate::factory()->create(['email' => 'ama@example.com', 'name' => 'Ama'])->id,
            'access_code_hash' => Hash::make('K7PM-Q2XD'),
            'email_status' => QuizInvitation::EMAIL_SENT,
            'imported_by' => $this->moderator->id,
        ]);
    }

    private function candidateStarts(): void
    {
        $this->postJson('/api/v1/candidate/sign-in', ['email' => 'ama@example.com', 'code' => 'K7PM-Q2XD'], self::SPA)->assertOk();
        $this->postJson('/api/v1/candidate/attempt', [], self::SPA)->assertOk();
    }

    private function action(string $what, int $minutes = 10, ?User $user = null)
    {
        return $this->actingAs($user ?? $this->invigilator)
            ->postJson("/api/v1/quizzes/{$this->quiz->id}/candidates/{$this->invitation->id}/{$what}", ['minutes' => $minutes]);
    }

    public function test_extra_time_moves_the_deadline_and_the_candidate_sees_it(): void
    {
        $this->candidateStarts();
        $deadline = $this->invitation->attempt()->first()->deadline_at;

        $this->action('extra-time', 15)->assertOk()->assertJsonPath('message', 'Ama has 15 more minutes.');

        $attempt = $this->invitation->attempt()->first();
        $this->assertEquals($deadline->copy()->addMinutes(15), $attempt->deadline_at);
        $this->assertSame(15, $attempt->extra_minutes);
        $this->getJson('/api/v1/candidate/attempt/clock', self::SPA)
            ->assertOk()
            ->assertJsonPath('data.deadline_at', $attempt->deadline_at->toJSON());
        $this->assertDatabaseHas('audit_logs', ['action' => 'quiz.extra_time']);
    }

    public function test_extra_time_after_the_time_ran_out_counts_from_now(): void
    {
        $this->candidateStarts();
        $this->travel(31)->minutes(); // ran out, not yet submitted

        $this->action('extra-time', 5)->assertOk();

        $this->assertEquals(now()->addMinutes(5)->startOfSecond(), $this->invitation->attempt()->first()->deadline_at->startOfSecond());
        $this->putJson('/api/v1/candidate/attempt/answers/1', ['answer' => 'A', 'change_number' => 1], self::SPA)->assertOk();
    }

    public function test_extra_time_needs_someone_sitting_the_quiz(): void
    {
        $this->action('extra-time')->assertUnprocessable()->assertJsonPath('message', "Ama hasn't started, so there is no time to add to yet.");

        $this->candidateStarts();
        $this->postJson('/api/v1/candidate/attempt/submit', [], self::SPA);
        $this->action('extra-time')->assertUnprocessable();
    }

    /**
     * Another candidate on this quiz, signed in (and started unless told not to) with their own code.
     */
    private function anotherCandidate(string $name, string $code, bool $starts = true): QuizInvitation
    {
        $invitation = QuizInvitation::forceCreate([
            'quiz_id' => $this->quiz->id,
            'candidate_id' => Candidate::factory()->create(['email' => strtolower($name) . '@example.com', 'name' => $name])->id,
            'access_code_hash' => Hash::make($code),
            'email_status' => QuizInvitation::EMAIL_SENT,
            'imported_by' => $this->moderator->id,
        ]);
        if ($starts) {
            $this->postJson('/api/v1/candidate/sign-in', ['email' => strtolower($name) . '@example.com', 'code' => $code], self::SPA)->assertOk();
            $this->postJson('/api/v1/candidate/attempt', [], self::SPA)->assertOk();
        }

        return $invitation;
    }

    public function test_extra_time_for_everyone_sitting_the_quiz(): void
    {
        $this->candidateStarts();                                // Ama: sitting
        $kofi = $this->anotherCandidate('Kofi', 'KOFI-2345');    // sitting
        $esi = $this->anotherCandidate('Esi', 'ESIE-3456');      // submits below
        $yaw = $this->anotherCandidate('Yaw', 'YAWY-4567', starts: false);
        $this->postJson('/api/v1/candidate/attempt/submit', [], self::SPA)->assertOk(); // Esi's session
        $amaDeadline = $this->invitation->attempt()->first()->deadline_at;
        $esiAttempt = $esi->attempt()->first();

        $this->actingAs($this->invigilator)
            ->postJson("/api/v1/quizzes/{$this->quiz->id}/extra-time", ['minutes' => 15])
            ->assertOk()
            ->assertJsonPath('message', '2 candidates have 15 more minutes.')
            ->assertJsonPath('data.candidates', 2);

        $this->assertEquals($amaDeadline->copy()->addMinutes(15), $this->invitation->attempt()->first()->deadline_at);
        $this->assertSame(15, $kofi->attempt()->first()->extra_minutes);
        // Submitted and not-yet-started candidates are left alone.
        $this->assertEquals($esiAttempt->deadline_at, $esi->attempt()->first()->deadline_at);
        $this->assertSame(0, (int) $esi->attempt()->first()->extra_minutes);
        $this->assertNull($yaw->attempt()->first());
        $this->assertDatabaseHas('audit_logs', ['action' => 'quiz.extra_time_all']);
    }

    public function test_extra_time_for_everyone_counts_from_now_once_time_ran_out(): void
    {
        $this->candidateStarts();
        $this->travel(31)->minutes(); // ran out, not yet submitted

        $this->actingAs($this->invigilator)->postJson("/api/v1/quizzes/{$this->quiz->id}/extra-time", ['minutes' => 5])
            ->assertOk()
            ->assertJsonPath('message', '1 candidate has 5 more minutes.');

        $this->assertEquals(now()->addMinutes(5)->startOfSecond(), $this->invitation->attempt()->first()->deadline_at->startOfSecond());
    }

    public function test_extra_time_for_everyone_needs_someone_sitting_the_quiz(): void
    {
        $this->actingAs($this->invigilator)->postJson("/api/v1/quizzes/{$this->quiz->id}/extra-time", ['minutes' => 10])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Nobody is sitting this quiz right now, so there is no one to give time to.');
        $this->assertDatabaseMissing('audit_logs', ['action' => 'quiz.extra_time_all']);
    }

    public function test_reopen_clears_the_mark_and_lets_the_candidate_carry_on(): void
    {
        $this->candidateStarts();
        $this->putJson('/api/v1/candidate/attempt/answers/1', ['answer' => 'A', 'change_number' => 1], self::SPA);
        $this->postJson('/api/v1/candidate/attempt/submit', [], self::SPA)->assertOk();

        $this->action('reopen', 20)->assertOk();

        $attempt = $this->invitation->attempt()->first();
        $this->assertNull($attempt->submitted_at);
        $this->assertNull($attempt->score);
        $this->assertSame($this->invigilator->id, $attempt->reopened_by);
        $this->assertEqualsWithDelta(now()->addMinutes(20)->timestamp, $attempt->deadline_at->timestamp, 2);
        $this->assertDatabaseHas('audit_logs', ['action' => 'quiz.attempt_reopened']);

        // The saved answer is still there, and they can change it and submit again.
        $this->getJson('/api/v1/candidate/attempt', self::SPA)->assertJsonPath('data.questions.0.answer', 'A');
        $this->putJson('/api/v1/candidate/attempt/answers/2', ['answer' => 'A', 'change_number' => 1], self::SPA)->assertOk();
        $this->postJson('/api/v1/candidate/attempt/submit', [], self::SPA)->assertOk()->assertJsonPath('data.max_score', 2);
    }

    public function test_a_reopened_candidate_can_sign_in_again_after_the_quiz_closed(): void
    {
        $this->candidateStarts();
        $this->postJson('/api/v1/candidate/attempt/submit', [], self::SPA);
        $this->quiz->update(['opens_at' => now()->subHours(3), 'closes_at' => now()->subMinute()]);

        $this->action('reopen', 10)->assertOk();

        $this->flushSession();
        $this->postJson('/api/v1/candidate/sign-in', ['email' => 'ama@example.com', 'code' => 'K7PM-Q2XD'], self::SPA)->assertOk();
        $this->postJson('/api/v1/candidate/attempt', [], self::SPA)->assertOk();
    }

    public function test_a_code_shown_on_screen_replaces_the_old_one_and_unblocks(): void
    {
        $this->invitation->forceFill(['failed_code_attempts' => 5, 'blocked_until' => now()->addHour()])->save();

        $code = $this->action('show-code')->assertOk()->json('data.code');

        $this->assertMatchesRegularExpression('/^[A-HJKMNP-Z2-9]{4}-[A-HJKMNP-Z2-9]{4}$/', $code);
        $this->postJson('/api/v1/candidate/sign-in', ['email' => 'ama@example.com', 'code' => 'K7PM-Q2XD'], self::SPA)->assertUnprocessable();
        $this->postJson('/api/v1/candidate/sign-in', ['email' => 'ama@example.com', 'code' => $code], self::SPA)->assertOk();
        $this->assertDatabaseHas('audit_logs', ['action' => 'quiz.code_shown']);
    }

    public function test_the_quiz_can_close_later(): void
    {
        $closes = $this->quiz->closes_at;

        $this->actingAs($this->invigilator)->postJson("/api/v1/quizzes/{$this->quiz->id}/extend", ['minutes' => 30])->assertOk();
        $this->assertEquals($closes->copy()->addMinutes(30), $this->quiz->fresh()->closes_at);

        // An already closed quiz opens again, until now + the minutes.
        $this->quiz->update(['opens_at' => now()->subHours(3), 'closes_at' => now()->subMinute()]);
        $this->actingAs($this->invigilator)->postJson("/api/v1/quizzes/{$this->quiz->id}/extend", ['minutes' => 15])->assertOk();
        $this->assertSame('open', $this->quiz->fresh()->status());
        $this->assertDatabaseHas('audit_logs', ['action' => 'quiz.extended']);
    }

    public function test_the_live_view_shows_progress_and_blocks(): void
    {
        $this->candidateStarts();
        $this->putJson('/api/v1/candidate/attempt/answers/1', ['answer' => 'A', 'change_number' => 1], self::SPA);

        // The moderator follows it; the invigilator runs it.
        foreach ([$this->moderator, $this->invigilator] as $user) {
            $this->actingAs($user)->getJson("/api/v1/quizzes/{$this->quiz->id}/candidates")
                ->assertJsonPath('data.0.live.answered', 1)
                ->assertJsonPath('data.0.live.questions', 2)
                ->assertJsonPath('data.0.live.reopened', false)
                ->assertJsonPath('data.0.blocked', false);
        }
    }

    public function test_invigilators_see_every_directorates_quizzes_and_their_results(): void
    {
        $elsewhere = Quiz::factory()->create(); // another directorate

        $ids = collect($this->actingAs($this->invigilator)->getJson('/api/v1/quizzes')->assertOk()->json('data'))->pluck('id');
        $this->assertEqualsCanonicalizing([$this->quiz->id, $elsewhere->id], $ids->all());
        // The moderator still sees only their own directorate's.
        $this->assertSame([$this->quiz->id], collect($this->actingAs($this->moderator)->getJson('/api/v1/quizzes')->json('data'))->pluck('id')->all());

        foreach ([$this->quiz, $elsewhere] as $quiz) {
            $this->actingAs($this->invigilator)->getJson("/api/v1/quizzes/{$quiz->id}")->assertOk();
            $this->actingAs($this->invigilator)->getJson("/api/v1/quizzes/{$quiz->id}/candidates")->assertOk();
            $this->actingAs($this->invigilator)->get("/api/v1/quizzes/{$quiz->id}/results/export")->assertOk();
        }

        // Closed quizzes too.
        $this->quiz->forceFill(['opens_at' => now()->subDays(3), 'closes_at' => now()->subDays(2)])->save();
        $this->actingAs($this->invigilator)->get("/api/v1/quizzes/{$this->quiz->id}/results/export")->assertOk();
    }

    public function test_invigilators_do_not_set_quizzes_up(): void
    {
        $as = $this->actingAs($this->invigilator);
        $quiz = "/api/v1/quizzes/{$this->quiz->id}";

        $as->postJson('/api/v1/quizzes', ['title' => 'New'])->assertForbidden();
        $as->putJson($quiz, ['title' => 'Renamed'])->assertForbidden();
        $as->deleteJson($quiz)->assertForbidden();
        $as->postJson("{$quiz}/candidates", ['rows' => []])->assertForbidden();
        $as->postJson("{$quiz}/candidates/send-codes")->assertForbidden();
        $as->deleteJson("{$quiz}/candidates/{$this->invitation->id}")->assertForbidden();
    }

    public function test_the_moderator_and_invigilators_can_resend_a_code_email(): void
    {
        Queue::fake();

        foreach ([$this->moderator, $this->invigilator] as $user) {
            $this->actingAs($user)->postJson("/api/v1/quizzes/{$this->quiz->id}/candidates/{$this->invitation->id}/resend")->assertOk();
        }
        $this->actingAs(User::factory()->examiner()->create(['directorate_id' => $this->quiz->directorate_id]))
            ->postJson("/api/v1/quizzes/{$this->quiz->id}/candidates/{$this->invitation->id}/resend")->assertForbidden();
    }

    public function test_only_invigilators_run_the_quiz_in_the_lab(): void
    {
        $examiner = User::factory()->examiner()->create(['directorate_id' => $this->quiz->directorate_id]);
        $other = User::factory()->moderator()->create();
        $itAdmin = User::factory()->superadmin()->create();

        // The quiz's own moderator set it up, but doesn't run it on the day.
        foreach ([$this->moderator, $examiner, $other, $itAdmin] as $user) {
            foreach (['extra-time', 'reopen', 'show-code'] as $what) {
                $this->action($what, 10, $user)->assertForbidden();
            }
            $this->actingAs($user)->postJson("/api/v1/quizzes/{$this->quiz->id}/extend", ['minutes' => 10])->assertForbidden();
            $this->actingAs($user)->postJson("/api/v1/quizzes/{$this->quiz->id}/extra-time", ['minutes' => 10])->assertForbidden();
        }
    }

    public function test_minutes_are_checked(): void
    {
        $this->actingAs($this->invigilator)->postJson("/api/v1/quizzes/{$this->quiz->id}/extra-time", ['minutes' => 0])
            ->assertJsonValidationErrors('minutes');
        $this->actingAs($this->invigilator)->postJson("/api/v1/quizzes/{$this->quiz->id}/extend", ['minutes' => 0])
            ->assertJsonValidationErrors('minutes');
        $this->actingAs($this->invigilator)->postJson("/api/v1/quizzes/{$this->quiz->id}/extend", ['minutes' => 500])
            ->assertJsonValidationErrors('minutes');
    }
}
