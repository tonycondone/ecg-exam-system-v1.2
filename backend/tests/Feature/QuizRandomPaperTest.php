<?php

namespace Tests\Feature;

use App\Enums\QuestionStatus;
use App\Models\Candidate;
use App\Models\Directorate;
use App\Models\JobRole;
use App\Models\Question;
use App\Models\QuestionVersion;
use App\Models\Quiz;
use App\Models\QuizInvitation;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * A different paper for each candidate: the quiz holds how many easy, medium
 * and hard questions to draw instead of a question set, and each candidate's
 * paper is drawn when they start, least-used questions first.
 */
class QuizRandomPaperTest extends TestCase
{
    use RefreshDatabase;

    private const SPA = ['Referer' => 'http://localhost'];

    private JobRole $jobRole;

    private Subject $subject;

    private User $moderator;

    protected function setUp(): void
    {
        parent::setUp();

        $directorate = Directorate::factory()->create();
        $this->jobRole = JobRole::factory()->create(['directorate_id' => $directorate->id]);
        $this->subject = Subject::factory()->create(['job_role_id' => $this->jobRole->id]);
        $this->moderator = User::factory()->moderator()->create(['directorate_id' => $directorate->id]);

        $this->approved(6, 'easy');
        $this->approved(4, 'medium');
    }

    private function approved(int $count, string $difficulty): void
    {
        $questions = Question::factory()->approved()->count($count)->create([
            'directorate_id' => $this->jobRole->directorate_id,
            'job_role_id' => $this->jobRole->id,
            'subject_id' => $this->subject->id,
        ]);
        QuestionVersion::whereIn('question_id', $questions->pluck('id'))->update(['difficulty' => $difficulty]);
    }

    private function payload(array $overrides = []): array
    {
        $opens = now()->addDay()->setTime(9, 0);

        return array_merge([
            'title' => 'Different papers',
            'job_role_id' => $this->jobRole->id,
            'question_mode' => 'random',
            'draw_counts' => ['easy' => 2, 'medium' => 1, 'hard' => 0],
            'opens_at' => $opens->toIso8601String(),
            'closes_at' => $opens->copy()->addHours(2)->toIso8601String(),
            'duration_minutes' => 60,
        ], $overrides);
    }

    private function openQuiz(array $counts = ['easy' => 2, 'medium' => 1, 'hard' => 0]): Quiz
    {
        return Quiz::factory()->random($counts)->create([
            'job_role_id' => $this->jobRole->id,
            'directorate_id' => $this->jobRole->directorate_id,
            'created_by' => $this->moderator->id,
            'opens_at' => now()->subMinutes(5),
            'closes_at' => now()->addHours(2),
        ]);
    }

    /**
     * A candidate signs in (a fresh session each) and starts; returns their question ids.
     */
    private function startAs(Quiz $quiz, string $email): array
    {
        QuizInvitation::forceCreate([
            'quiz_id' => $quiz->id,
            'candidate_id' => Candidate::factory()->create(['email' => $email])->id,
            'access_code_hash' => Hash::make('K7PM-Q2XD'),
            'email_status' => QuizInvitation::EMAIL_SENT,
            'imported_by' => $this->moderator->id,
        ]);
        $this->flushSession();
        $this->postJson('/api/v1/candidate/sign-in', ['email' => $email, 'code' => 'K7PM-Q2XD'], self::SPA)->assertOk();
        $response = $this->postJson('/api/v1/candidate/attempt', [], self::SPA)->assertOk();

        return QuestionVersion::whereIn('question_text', array_column($response->json('data.questions'), 'question_text'))
            ->pluck('question_id')->all();
    }

    public function test_moderator_creates_a_quiz_without_a_question_set(): void
    {
        $this->actingAs($this->moderator)->postJson('/api/v1/quizzes', $this->payload())
            ->assertCreated()
            ->assertJsonPath('data.question_mode', 'random')
            ->assertJsonPath('data.generated_set_id', null)
            ->assertJsonPath('data.draw_counts', ['easy' => 2, 'medium' => 1, 'hard' => 0])
            ->assertJsonPath('data.question_count', 3);
    }

    public function test_can_limit_the_draw_to_one_subject(): void
    {
        $this->actingAs($this->moderator)->postJson('/api/v1/quizzes', $this->payload(['subject_id' => $this->subject->id]))
            ->assertCreated()
            ->assertJsonPath('data.subject.name', $this->subject->name);

        $otherSubject = Subject::factory()->create();
        $this->actingAs($this->moderator)->postJson('/api/v1/quizzes', $this->payload(['subject_id' => $otherSubject->id]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('subject_id');
    }

    public function test_cannot_ask_for_more_than_the_bank_has(): void
    {
        $errors = $this->actingAs($this->moderator)
            ->postJson('/api/v1/quizzes', $this->payload(['draw_counts' => ['easy' => 7, 'medium' => 1, 'hard' => 1]]))
            ->assertUnprocessable()
            ->json('errors');
        $this->assertSame(['Only 6 easy questions are approved.'], $errors['draw_counts.easy']);
        $this->assertSame(['Only 0 hard questions are approved.'], $errors['draw_counts.hard']);
        $this->assertArrayNotHasKey('draw_counts.medium', $errors);

        $this->actingAs($this->moderator)
            ->postJson('/api/v1/quizzes', $this->payload(['draw_counts' => ['easy' => 0, 'medium' => 0, 'hard' => 0]]))
            ->assertUnprocessable()
            ->assertJsonPath('errors.draw_counts.0', 'Ask for at least one question.');
    }

    public function test_the_same_paper_mode_still_needs_a_question_set(): void
    {
        $this->actingAs($this->moderator)
            ->postJson('/api/v1/quizzes', $this->payload(['question_mode' => 'set']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('generated_set_id');
    }

    public function test_each_candidate_gets_the_mix_with_questions_spread_evenly(): void
    {
        $quiz = $this->openQuiz();
        $easy = QuestionVersion::where('difficulty', 'easy')->pluck('question_id')->unique()->all();

        $papers = [];
        foreach (['a', 'b', 'c'] as $who) {
            $papers[] = $this->startAs($quiz, "{$who}@example.com");
        }

        foreach ($papers as $paper) {
            $this->assertCount(3, $paper);
            $this->assertCount(2, array_intersect($paper, $easy));
        }
        // 3 papers x 2 easy from 6, least-used first: each easy question exactly once.
        $usedEasy = array_merge(...array_map(fn ($p) => array_values(array_intersect($p, $easy)), $papers));
        $this->assertEqualsCanonicalizing($easy, $usedEasy);
        // 3 papers x 1 medium from 4: three different ones.
        $usedMedium = array_merge(...array_map(fn ($p) => array_values(array_diff($p, $easy)), $papers));
        $this->assertCount(3, array_unique($usedMedium));
    }

    public function test_a_paper_is_drawn_once_and_resumed(): void
    {
        $quiz = $this->openQuiz();
        $first = $this->startAs($quiz, 'a@example.com');

        $again = $this->postJson('/api/v1/candidate/attempt', [], self::SPA)->json('data.questions');
        $this->assertEqualsCanonicalizing(
            $first,
            QuestionVersion::whereIn('question_text', array_column($again, 'question_text'))->pluck('question_id')->all(),
        );
    }

    public function test_starting_fails_clearly_when_the_bank_has_shrunk(): void
    {
        $quiz = $this->openQuiz(['easy' => 5, 'medium' => 0, 'hard' => 0]);
        Question::whereIn('id', QuestionVersion::where('difficulty', 'easy')->limit(2)->pluck('question_id'))
            ->update(['status' => QuestionStatus::Archived]);

        QuizInvitation::forceCreate([
            'quiz_id' => $quiz->id,
            'candidate_id' => Candidate::factory()->create(['email' => 'a@example.com'])->id,
            'access_code_hash' => Hash::make('K7PM-Q2XD'),
            'email_status' => QuizInvitation::EMAIL_SENT,
            'imported_by' => $this->moderator->id,
        ]);
        $this->postJson('/api/v1/candidate/sign-in', ['email' => 'a@example.com', 'code' => 'K7PM-Q2XD'], self::SPA)->assertOk();

        $this->postJson('/api/v1/candidate/attempt', [], self::SPA)
            ->assertUnprocessable()
            ->assertJsonPath('message', 'This quiz needs more approved questions than the bank now has. Tell the exam moderator.');
        $this->assertNull(QuizInvitation::first()->attempt);
    }

    public function test_the_draw_is_fixed_once_a_candidate_has_started(): void
    {
        $quiz = $this->openQuiz();
        $this->startAs($quiz, 'a@example.com');

        $same = [
            'title' => $quiz->title,
            'job_role_id' => $quiz->job_role_id,
            'question_mode' => 'random',
            'draw_counts' => ['easy' => 2, 'medium' => 1, 'hard' => 0],
            'opens_at' => $quiz->opens_at->toIso8601String(),
            'closes_at' => $quiz->closes_at->toIso8601String(),
            'duration_minutes' => $quiz->duration_minutes,
            'pass_mark_percent' => $quiz->pass_mark_percent,
        ];

        $this->actingAs($this->moderator)->putJson("/api/v1/quizzes/{$quiz->id}", [...$same, 'draw_counts' => ['easy' => 1, 'medium' => 1, 'hard' => 0]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('draw_counts');
        $this->actingAs($this->moderator)->putJson("/api/v1/quizzes/{$quiz->id}", [...$same, 'title' => 'Renamed'])
            ->assertOk();
    }
}
