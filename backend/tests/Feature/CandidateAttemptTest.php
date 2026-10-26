<?php

namespace Tests\Feature;

use App\Enums\QuestionType;
use App\Http\Controllers\Api\CandidateAttemptController;
use App\Http\Middleware\EnsureCandidateSession;
use App\Models\Candidate;
use App\Models\GeneratedSetQuestion;
use App\Models\Question;
use App\Models\QuestionVersion;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\QuizInvitation;
use App\Models\User;
use App\Support\Xlsx;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Quizzes (phase 4): starting, the questions without their answers, saving
 * answers as they are chosen, resuming, and the deadline.
 */
class CandidateAttemptTest extends TestCase
{
    use RefreshDatabase;

    private const SPA = ['Referer' => 'http://localhost'];

    private Quiz $quiz;

    private QuizInvitation $invitation;

    /** @var list<QuestionVersion> */
    private array $versions;

    protected function setUp(): void
    {
        parent::setUp();

        $this->quiz = Quiz::factory()->create(['opens_at' => now()->subMinutes(10), 'closes_at' => now()->addHours(2), 'duration_minutes' => 45]);
        $version = function (array $attributes): QuestionVersion {
            // A question comes with its first version; make that the one we want.
            $version = QuestionVersion::where('question_id', Question::factory()->approved()->create()->id)->firstOrFail();
            $version->update($attributes);

            return $version;
        };
        $mcq = ['question_type' => QuestionType::Mcq, 'options' => [['key' => 'A', 'text' => 'Red'], ['key' => 'B', 'text' => 'Green and yellow'], ['key' => 'C', 'text' => 'Blue']], 'explanation' => 'Secret explanation.'];
        $this->versions = [
            $version([...$mcq, 'question_text' => 'Which colour is the earth conductor?', 'correct_answer' => 'B']),
            $version([
                'question_text' => 'An 11 kV line can be worked on live.',
                'question_type' => QuestionType::TrueFalse,
                'options' => null,
                'correct_answer' => 'false',
            ]),
            $version([...$mcq, 'question_text' => 'What must you wear at height?', 'correct_answer' => 'A']),
        ];
        // Stored in the set in a different order from creation: position decides.
        foreach ([2 => 0, 1 => 1, 3 => 2] as $position => $i) {
            GeneratedSetQuestion::create([
                'generated_set_id' => $this->quiz->generated_set_id,
                'question_id' => $this->versions[$i]->question_id,
                'question_version_id' => $this->versions[$i]->id,
                'position' => $position,
            ]);
        }

        $this->invitation = QuizInvitation::forceCreate([
            'quiz_id' => $this->quiz->id,
            'candidate_id' => Candidate::factory()->create(['email' => 'ama@example.com'])->id,
            'access_code_hash' => Hash::make('K7PM-Q2XD'),
            'email_status' => QuizInvitation::EMAIL_SENT,
            'imported_by' => User::factory()->moderator()->create()->id,
        ]);

        $this->postJson('/api/v1/candidate/sign-in', ['email' => 'ama@example.com', 'code' => 'K7PM-Q2XD'], self::SPA)->assertOk();
    }

    private function start()
    {
        return $this->postJson('/api/v1/candidate/attempt', [], self::SPA);
    }

    private function save(int $position, ?string $answer, int $change)
    {
        return $this->putJson("/api/v1/candidate/attempt/answers/{$position}", ['answer' => $answer, 'change_number' => $change], self::SPA);
    }

    public function test_starting_sets_the_deadline_and_lists_the_questions_without_answers(): void
    {
        $this->travelTo(now()->startOfMinute());
        $response = $this->start()->assertOk();

        $response->assertJsonPath('data.attempt.deadline_at', now()->addMinutes(45)->toJSON())
            ->assertJsonCount(3, 'data.questions')
            ->assertJsonPath('data.questions.0.position', 1)
            ->assertJsonPath('data.questions.0.question_text', 'An 11 kV line can be worked on live.')
            ->assertJsonPath('data.questions.0.options', [['key' => 'true', 'text' => 'True'], ['key' => 'false', 'text' => 'False']])
            ->assertJsonPath('data.questions.1.question_text', 'Which colour is the earth conductor?')
            ->assertJsonPath('data.questions.1.answer', null);

        $body = $response->getContent();
        $this->assertStringNotContainsString('correct_answer', $body);
        $this->assertStringNotContainsString('explanation', $body);
        $this->assertStringNotContainsString('Secret explanation.', $body);

        $this->getJson('/api/v1/candidate/session', self::SPA)->assertJsonPath('data.attempt.state', 'in_progress');
    }

    public function test_starting_again_resumes_with_the_saved_answers(): void
    {
        $deadline = $this->start()->json('data.attempt.deadline_at');
        $this->save(2, 'B', 1)->assertOk();

        $this->travel(10)->minutes();
        $this->start()->assertOk()
            ->assertJsonPath('data.attempt.deadline_at', $deadline)
            ->assertJsonPath('data.questions.1.answer', 'B')
            ->assertJsonPath('data.questions.1.change_number', 1);
        $this->assertSame(3, $this->invitation->attempt->questions()->count());
    }

    public function test_an_older_save_arriving_late_does_not_overwrite_a_newer_one(): void
    {
        $this->start();
        $this->save(2, 'C', 2)->assertOk()->assertJsonPath('data.ignored', false);
        $this->save(2, 'A', 1)->assertOk()->assertJsonPath('data.ignored', true)->assertJsonPath('data.answer', 'C');

        $this->save(2, null, 3)->assertOk()->assertJsonPath('data.answer', null); // cleared
    }

    public function test_only_the_questions_own_choices_are_accepted(): void
    {
        $this->start();
        $this->save(1, 'A', 1)->assertUnprocessable();
        $this->save(1, 'false', 1)->assertOk();
        $this->save(2, 'Z', 1)->assertUnprocessable();
        $this->save(9, 'A', 1)->assertNotFound();
    }

    public function test_answers_stop_at_the_deadline(): void
    {
        $this->start();

        $this->travel(45)->minutes();
        $this->save(2, 'B', 1)->assertOk(); // within the grace period

        $this->travel(CandidateAttemptController::GRACE_SECONDS + 1)->seconds();
        $this->save(2, 'C', 2)->assertUnprocessable()->assertJsonPath('code', 'time_up');
    }

    public function test_no_answers_before_starting_or_after_submitting(): void
    {
        $this->save(1, 'true', 1)->assertNotFound()->assertJsonPath('code', 'not_started');
        $this->getJson('/api/v1/candidate/attempt', self::SPA)->assertNotFound();

        $this->start();
        $this->invitation->attempt->forceFill(['submitted_at' => now()])->save();
        $this->save(1, 'true', 1)->assertUnprocessable()->assertJsonPath('code', 'submitted');
    }

    public function test_cannot_start_once_the_quiz_has_closed_but_can_finish(): void
    {
        $this->start();
        $this->quiz->update(['opens_at' => now()->subHours(3), 'closes_at' => now()->subMinute()]);

        // Already in it: signing in again (another computer) still works.
        $this->flushSession();
        $this->postJson('/api/v1/candidate/sign-in', ['email' => 'ama@example.com', 'code' => 'K7PM-Q2XD'], self::SPA)->assertOk();
        $this->save(2, 'B', 1)->assertOk();
    }

    public function test_a_closed_quiz_cannot_be_started(): void
    {
        $this->quiz->update(['opens_at' => now()->subHours(3), 'closes_at' => now()->subMinute()]);

        $this->start()->assertUnprocessable()->assertJsonPath('message', 'This quiz has closed, so it can no longer be started.');
    }

    public function test_a_quiz_without_questions_cannot_be_started(): void
    {
        GeneratedSetQuestion::query()->delete();

        $this->start()->assertUnprocessable()->assertJsonPath('message', 'This quiz has no questions yet. Tell the exam moderator.');
    }

    public function test_submitting_marks_the_quiz(): void
    {
        $this->quiz->update(['pass_mark_percent' => 60]);
        $this->start();
        $this->save(1, 'false', 1); // right (true/false)
        $this->save(2, 'B', 1);     // right
        $this->save(3, 'C', 1);     // wrong

        $this->postJson('/api/v1/candidate/attempt/submit', [], self::SPA)
            ->assertOk()
            ->assertJsonPath('message', 'Your quiz has been submitted.')
            ->assertJsonPath('data.score', 2)
            ->assertJsonPath('data.max_score', 3)
            ->assertJsonPath('data.percent', 66.67)
            ->assertJsonPath('data.passed', true)
            ->assertJsonPath('data.pass_mark_percent', 60);

        $attempt = $this->invitation->attempt()->first();
        $this->assertSame('candidate', $attempt->submitted_via);
        $this->assertEquals([true, true, false], $attempt->questions->pluck('is_correct')->all());

        // Answers are now fixed, and submitting again changes nothing.
        $this->save(3, 'A', 2)->assertUnprocessable()->assertJsonPath('code', 'submitted');
        $this->postJson('/api/v1/candidate/attempt/submit', [], self::SPA)->assertOk()->assertJsonPath('data.score', 2);
        $this->getJson('/api/v1/candidate/session', self::SPA)
            ->assertJsonPath('data.attempt.state', 'submitted')
            ->assertJsonPath('data.result.score', 2);
    }

    public function test_below_the_pass_mark_fails_and_unanswered_questions_score_nothing(): void
    {
        $this->start(); // pass mark 80
        $this->save(2, 'B', 1); // 1 of 3

        $this->postJson('/api/v1/candidate/attempt/submit', [], self::SPA)
            ->assertJsonPath('data.score', 1)
            ->assertJsonPath('data.percent', 33.33)
            ->assertJsonPath('data.passed', false);
    }

    public function test_the_scheduled_job_submits_attempts_whose_time_ran_out(): void
    {
        $this->start();
        $this->save(2, 'B', 1);
        $deadline = $this->invitation->attempt()->first()->deadline_at;

        $this->travel(45)->minutes();
        $this->artisan('quiz:submit-expired')->assertSuccessful(); // still within the grace period
        $this->assertNull($this->invitation->attempt()->first()->submitted_at);

        $this->travel(5)->minutes();
        $this->artisan('quiz:submit-expired')->expectsOutputToContain('Submitted 1 attempt')->assertSuccessful();

        $attempt = $this->invitation->attempt()->first();
        $this->assertSame('time_up', $attempt->submitted_via);
        $this->assertEquals($deadline, $attempt->submitted_at); // counted at the deadline
        $this->assertSame(1, $attempt->score);
    }

    public function test_coming_back_after_the_time_ran_out_shows_the_result(): void
    {
        $this->start();
        $this->save(2, 'B', 1);

        $this->travel(2)->hours();
        $this->getJson('/api/v1/candidate/attempt', self::SPA)
            ->assertOk()
            ->assertJsonPath('data.result.score', 1)
            ->assertJsonPath('data.result.max_score', 3);
    }

    public function test_the_moderator_list_shows_who_has_submitted(): void
    {
        $this->start();
        $this->postJson('/api/v1/candidate/attempt/submit', [], self::SPA);

        $moderator = User::factory()->moderator()->create(['directorate_id' => $this->quiz->directorate_id]);
        $this->actingAs($moderator)->getJson("/api/v1/quizzes/{$this->quiz->id}/candidates")
            ->assertJsonPath('data.0.started', true)
            ->assertJsonPath('data.0.submitted', true);
    }

    public function test_answers_can_be_reviewed_only_after_submitting(): void
    {
        $this->start();
        $this->getJson('/api/v1/candidate/attempt/review', self::SPA)->assertForbidden()->assertJsonPath('code', 'not_submitted');

        $this->save(2, 'C', 1); // wrong; B is right
        $this->postJson('/api/v1/candidate/attempt/submit', [], self::SPA);

        $this->getJson('/api/v1/candidate/attempt/review', self::SPA)
            ->assertOk()
            ->assertJsonPath('data.result.score', 0)
            ->assertJsonPath('data.questions.1.question_text', 'Which colour is the earth conductor?')
            ->assertJsonPath('data.questions.1.answer', 'C')
            ->assertJsonPath('data.questions.1.correct_answer', 'B')
            ->assertJsonPath('data.questions.1.is_correct', false)
            ->assertJsonPath('data.questions.1.explanation', 'Secret explanation.')
            ->assertJsonPath('data.questions.0.answer', null);
    }

    public function test_the_moderator_sees_results_filters_and_a_summary(): void
    {
        $this->start();
        $this->save(1, 'false', 1);
        $this->save(2, 'B', 1);
        $this->save(3, 'A', 1);
        $this->postJson('/api/v1/candidate/attempt/submit', [], self::SPA); // 3/3, passed

        $kofi = $this->otherCandidate('kofi@example.com');  // started, then the time ran out
        QuizAttempt::forceCreate(['quiz_invitation_id' => $kofi->id, 'started_at' => now()->subHours(2), 'deadline_at' => now()->subHour()]);
        $this->otherCandidate('esi@example.com');            // never started

        $moderator = User::factory()->moderator()->create(['directorate_id' => $this->quiz->directorate_id]);
        $list = fn (string $filter = '') => $this->actingAs($moderator)->getJson("/api/v1/quizzes/{$this->quiz->id}/candidates?result={$filter}");

        // Opening the results marks Kofi, whose time ran out.
        $list()->assertOk()->assertJsonCount(3, 'data');
        $this->assertSame('time_up', $kofi->attempt()->first()->submitted_via);

        $list('passed')->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.candidate.email', 'ama@example.com')
            ->assertJsonPath('data.0.result.score', 3)
            ->assertJsonPath('data.0.result.percent', 100)
            ->assertJsonPath('data.0.result.passed', true);
        $list('failed')->assertJsonCount(1, 'data')->assertJsonPath('data.0.candidate.email', 'kofi@example.com');
        $list('not_started')->assertJsonCount(1, 'data')->assertJsonPath('data.0.candidate.email', 'esi@example.com');
        $list('submitted')->assertJsonCount(2, 'data');

        $this->actingAs($moderator)->getJson("/api/v1/quizzes/{$this->quiz->id}")
            ->assertJsonPath('data.results', ['started' => 2, 'submitted' => 2, 'passed' => 1, 'average_percent' => 50]);
    }

    public function test_results_export_as_a_workbook(): void
    {
        $this->start();
        $this->save(2, 'B', 1);
        $this->postJson('/api/v1/candidate/attempt/submit', [], self::SPA);
        $this->otherCandidate('esi@example.com');

        $moderator = User::factory()->moderator()->create(['directorate_id' => $this->quiz->directorate_id]);
        $response = $this->actingAs($moderator)->get("/api/v1/quizzes/{$this->quiz->id}/results/export")->assertOk();
        $this->assertStringContainsString('-results.xlsx', $response->headers->get('Content-Disposition'));

        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        file_put_contents($path, $response->getContent());
        $rows = Xlsx::rows($path);
        unlink($path);

        $this->assertSame(['Name', 'Email', 'Phone', 'Staff ID', 'Status', 'Score', 'Out of', 'Percent', 'Result', 'Started', 'Submitted', 'Submitted by'], $rows[1]);
        $byEmail = collect(array_slice($rows, 1))->keyBy(1);
        $this->assertSame(['Submitted', '1', '3', '33.33', 'Not passed'], array_slice($byEmail['ama@example.com'], 4, 5));
        $this->assertSame('Candidate', $byEmail['ama@example.com'][11]);
        $this->assertSame('Not started', $byEmail['esi@example.com'][4]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'quiz.results_exported']);

        $examiner = User::factory()->examiner()->create(['directorate_id' => $this->quiz->directorate_id]);
        $this->actingAs($examiner)->get("/api/v1/quizzes/{$this->quiz->id}/results/export")->assertForbidden();
    }

    private function otherCandidate(string $email): QuizInvitation
    {
        return QuizInvitation::forceCreate([
            'quiz_id' => $this->quiz->id,
            'candidate_id' => Candidate::factory()->create(['email' => $email])->id,
            'email_status' => QuizInvitation::EMAIL_SENT,
            'imported_by' => $this->invitation->imported_by,
        ]);
    }

    public function test_needs_a_candidate_session(): void
    {
        $this->flushSession();
        $this->withSession([EnsureCandidateSession::KEY => null]);

        $this->start()->assertUnauthorized();
    }
}
