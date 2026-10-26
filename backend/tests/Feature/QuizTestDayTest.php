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
use Tests\TestCase;

/**
 * Quizzes (phase 7): what a moderator does on the day - extra time, reopen,
 * a code shown on screen, a later closing time - and the live view.
 */
class QuizTestDayTest extends TestCase
{
    use RefreshDatabase;

    private const SPA = ['Referer' => 'http://localhost'];

    private Quiz $quiz;

    private QuizInvitation $invitation;

    private User $moderator;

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
        return $this->actingAs($user ?? $this->moderator)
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

    public function test_reopen_clears_the_mark_and_lets_the_candidate_carry_on(): void
    {
        $this->candidateStarts();
        $this->putJson('/api/v1/candidate/attempt/answers/1', ['answer' => 'A', 'change_number' => 1], self::SPA);
        $this->postJson('/api/v1/candidate/attempt/submit', [], self::SPA)->assertOk();

        $this->action('reopen', 20)->assertOk();

        $attempt = $this->invitation->attempt()->first();
        $this->assertNull($attempt->submitted_at);
        $this->assertNull($attempt->score);
        $this->assertSame($this->moderator->id, $attempt->reopened_by);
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

        $this->actingAs($this->moderator)->postJson("/api/v1/quizzes/{$this->quiz->id}/extend", ['minutes' => 30])->assertOk();
        $this->assertEquals($closes->copy()->addMinutes(30), $this->quiz->fresh()->closes_at);

        // An already closed quiz opens again, until now + the minutes.
        $this->quiz->update(['opens_at' => now()->subHours(3), 'closes_at' => now()->subMinute()]);
        $this->actingAs($this->moderator)->postJson("/api/v1/quizzes/{$this->quiz->id}/extend", ['minutes' => 15])->assertOk();
        $this->assertSame('open', $this->quiz->fresh()->status());
        $this->assertDatabaseHas('audit_logs', ['action' => 'quiz.extended']);
    }

    public function test_the_live_view_shows_progress_and_blocks(): void
    {
        $this->candidateStarts();
        $this->putJson('/api/v1/candidate/attempt/answers/1', ['answer' => 'A', 'change_number' => 1], self::SPA);

        $this->actingAs($this->moderator)->getJson("/api/v1/quizzes/{$this->quiz->id}/candidates")
            ->assertJsonPath('data.0.live.answered', 1)
            ->assertJsonPath('data.0.live.questions', 2)
            ->assertJsonPath('data.0.live.reopened', false)
            ->assertJsonPath('data.0.blocked', false);
    }

    public function test_only_the_quizzes_own_moderators(): void
    {
        $examiner = User::factory()->examiner()->create(['directorate_id' => $this->quiz->directorate_id]);
        $other = User::factory()->moderator()->create();

        foreach ([$examiner, $other] as $user) {
            foreach (['extra-time', 'reopen', 'show-code'] as $what) {
                $this->action($what, 10, $user)->assertForbidden();
            }
            $this->actingAs($user)->postJson("/api/v1/quizzes/{$this->quiz->id}/extend", ['minutes' => 10])->assertForbidden();
        }
    }

    public function test_minutes_are_checked(): void
    {
        $this->actingAs($this->moderator)->postJson("/api/v1/quizzes/{$this->quiz->id}/extend", ['minutes' => 0])
            ->assertJsonValidationErrors('minutes');
        $this->actingAs($this->moderator)->postJson("/api/v1/quizzes/{$this->quiz->id}/extend", ['minutes' => 500])
            ->assertJsonValidationErrors('minutes');
    }
}
