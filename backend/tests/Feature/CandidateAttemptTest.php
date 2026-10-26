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
use App\Models\QuizInvitation;
use App\Models\User;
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

    public function test_needs_a_candidate_session(): void
    {
        $this->flushSession();
        $this->withSession([EnsureCandidateSession::KEY => null]);

        $this->start()->assertUnauthorized();
    }
}
