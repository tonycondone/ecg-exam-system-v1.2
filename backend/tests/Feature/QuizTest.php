<?php

namespace Tests\Feature;

use App\Models\Candidate;
use App\Models\Directorate;
use App\Models\GeneratedSet;
use App\Models\JobRole;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\QuizInvitation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Quizzes (phase 1): exam moderators create, edit and delete quizzes for their
 * own directorate, built on a question set drawn for the chosen job role.
 * Once a candidate has started, the paper, timing and pass mark are fixed.
 */
class QuizTest extends TestCase
{
    use RefreshDatabase;

    private Directorate $directorate;

    private JobRole $jobRole;

    private GeneratedSet $set;

    private User $moderator;

    protected function setUp(): void
    {
        parent::setUp();

        $this->directorate = Directorate::factory()->create();
        $this->jobRole = JobRole::factory()->create(['directorate_id' => $this->directorate->id]);
        $this->moderator = User::factory()->moderator()->create(['directorate_id' => $this->directorate->id]);
        $this->set = GeneratedSet::factory()->create([
            'job_role_id' => $this->jobRole->id,
            'generated_by' => $this->moderator->id,
            'question_count' => 50,
        ]);
    }

    private function payload(array $overrides = []): array
    {
        $opens = now()->addDay()->setTime(9, 0);

        return array_merge([
            'title' => 'Line technician recruitment',
            'instructions' => 'Answer every question.',
            'job_role_id' => $this->jobRole->id,
            'generated_set_id' => $this->set->id,
            'opens_at' => $opens->toIso8601String(),
            'closes_at' => $opens->copy()->addHours(2)->toIso8601String(),
            'duration_minutes' => 60,
            'pass_mark_percent' => 75,
        ], $overrides);
    }

    private function quiz(array $attributes = []): Quiz
    {
        return Quiz::factory()->create(array_merge([
            'generated_set_id' => $this->set->id,
            'created_by' => $this->moderator->id,
        ], $attributes));
    }

    private function startAttempt(Quiz $quiz): void
    {
        $invitation = QuizInvitation::forceCreate([
            'quiz_id' => $quiz->id,
            'candidate_id' => Candidate::factory()->create()->id,
            'access_code_hash' => Hash::make('ABCD1234'),
            'imported_by' => $this->moderator->id,
        ]);
        QuizAttempt::forceCreate([
            'quiz_invitation_id' => $invitation->id,
            'started_at' => now(),
            'deadline_at' => now()->addHour(),
        ]);
    }

    public function test_moderator_creates_a_quiz(): void
    {
        $response = $this->actingAs($this->moderator)
            ->postJson('/api/v1/quizzes', $this->payload())
            ->assertCreated()
            ->assertJsonPath('data.title', 'Line technician recruitment')
            ->assertJsonPath('data.job_role.name', $this->jobRole->name)
            ->assertJsonPath('data.question_set.question_count', 50)
            ->assertJsonPath('data.pass_mark_percent', 75)
            ->assertJsonPath('data.requires_safe_exam_browser', false)
            ->assertJsonPath('data.status', 'scheduled')
            ->assertJsonPath('data.candidates_count', 0)
            ->assertJsonPath('data.started', false);

        $quiz = Quiz::findOrFail($response->json('data.id'));
        $this->assertSame($this->directorate->id, $quiz->directorate_id);
        $this->assertSame($this->moderator->id, $quiz->created_by);
        $this->assertDatabaseHas('audit_logs', ['action' => 'quiz.created']);
    }

    public function test_pass_mark_defaults_to_80(): void
    {
        $this->actingAs($this->moderator)
            ->postJson('/api/v1/quizzes', $this->payload(['pass_mark_percent' => null]))
            ->assertCreated()
            ->assertJsonPath('data.pass_mark_percent', 80);
    }

    public function test_safe_exam_browser_requirement_is_saved_without_enforcement(): void
    {
        $response = $this->actingAs($this->moderator)
            ->postJson('/api/v1/quizzes', $this->payload(['requires_safe_exam_browser' => true]))
            ->assertCreated()
            ->assertJsonPath('data.requires_safe_exam_browser', true);

        $quiz = Quiz::findOrFail($response->json('data.id'));
        $this->assertTrue($quiz->requires_safe_exam_browser);
    }

    public function test_moderator_lists_only_their_directorates_quizzes(): void
    {
        $mine = $this->quiz();
        Quiz::factory()->create(); // another directorate's

        $this->actingAs($this->moderator)
            ->getJson('/api/v1/quizzes')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $mine->id);
    }

    public function test_examiners_and_superadmins_cannot_use_quizzes(): void
    {
        $quiz = $this->quiz();
        $examiner = User::factory()->examiner()->create(['directorate_id' => $this->directorate->id]);
        $superadmin = User::factory()->superadmin()->create();

        foreach ([$examiner, $superadmin] as $user) {
            $this->actingAs($user)->getJson('/api/v1/quizzes')->assertForbidden();
            $this->actingAs($user)->postJson('/api/v1/quizzes', $this->payload())->assertForbidden();
            $this->actingAs($user)->getJson("/api/v1/quizzes/{$quiz->id}")->assertForbidden();
            $this->actingAs($user)->deleteJson("/api/v1/quizzes/{$quiz->id}")->assertForbidden();
        }
    }

    public function test_another_directorates_moderator_cannot_touch_a_quiz(): void
    {
        $quiz = $this->quiz();
        $other = User::factory()->moderator()->create();

        $this->actingAs($other)->getJson("/api/v1/quizzes/{$quiz->id}")->assertForbidden();
        $this->actingAs($other)->putJson("/api/v1/quizzes/{$quiz->id}", $this->payload())->assertForbidden();
        $this->actingAs($other)->deleteJson("/api/v1/quizzes/{$quiz->id}")->assertForbidden();
    }

    public function test_question_set_must_be_drawn_for_the_job_role(): void
    {
        $otherRole = JobRole::factory()->create(['directorate_id' => $this->directorate->id]);

        $this->actingAs($this->moderator)
            ->postJson('/api/v1/quizzes', $this->payload(['job_role_id' => $otherRole->id]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('generated_set_id');
    }

    public function test_job_role_and_set_must_be_from_own_directorate(): void
    {
        $foreignSet = GeneratedSet::factory()->create();

        $this->actingAs($this->moderator)
            ->postJson('/api/v1/quizzes', $this->payload([
                'job_role_id' => $foreignSet->job_role_id,
                'generated_set_id' => $foreignSet->id,
            ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['job_role_id', 'generated_set_id']);
    }

    public function test_closing_time_must_be_after_opening_time(): void
    {
        $opens = now()->addDay();

        $this->actingAs($this->moderator)
            ->postJson('/api/v1/quizzes', $this->payload([
                'opens_at' => $opens->toIso8601String(),
                'closes_at' => $opens->copy()->subHour()->toIso8601String(),
            ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('closes_at');
    }

    public function test_time_allowed_cannot_exceed_the_window(): void
    {
        $this->actingAs($this->moderator)
            ->postJson('/api/v1/quizzes', $this->payload(['duration_minutes' => 150]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('duration_minutes');
    }

    public function test_pass_mark_must_be_between_1_and_100(): void
    {
        $this->actingAs($this->moderator)
            ->postJson('/api/v1/quizzes', $this->payload(['pass_mark_percent' => 101]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('pass_mark_percent');
    }

    public function test_moderator_edits_a_quiz(): void
    {
        $quiz = $this->quiz();

        $this->actingAs($this->moderator)
            ->putJson("/api/v1/quizzes/{$quiz->id}", $this->payload(['title' => 'Renamed', 'pass_mark_percent' => 70]))
            ->assertOk()
            ->assertJsonPath('data.title', 'Renamed')
            ->assertJsonPath('data.pass_mark_percent', 70);

        $this->assertDatabaseHas('audit_logs', ['action' => 'quiz.updated']);
    }

    public function test_paper_timing_and_pass_mark_are_fixed_once_started(): void
    {
        $quiz = $this->quiz(['pass_mark_percent' => 80]);
        $this->startAttempt($quiz);

        $same = [
            'opens_at' => $quiz->opens_at->toIso8601String(),
            'closes_at' => $quiz->closes_at->toIso8601String(),
            'duration_minutes' => $quiz->duration_minutes,
            'pass_mark_percent' => 80,
        ];

        $this->actingAs($this->moderator)
            ->putJson("/api/v1/quizzes/{$quiz->id}", $this->payload([...$same, 'pass_mark_percent' => 50, 'duration_minutes' => 30]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['pass_mark_percent', 'duration_minutes']);

        // The title and instructions can still be corrected.
        $this->actingAs($this->moderator)
            ->putJson("/api/v1/quizzes/{$quiz->id}", $this->payload([...$same, 'title' => 'Typo fixed']))
            ->assertOk()
            ->assertJsonPath('data.started', true);
    }

    public function test_moderator_deletes_a_quiz_nobody_started(): void
    {
        $quiz = $this->quiz();

        $this->actingAs($this->moderator)->deleteJson("/api/v1/quizzes/{$quiz->id}")->assertOk();

        $this->assertModelMissing($quiz);
        $this->assertDatabaseHas('audit_logs', ['action' => 'quiz.deleted']);
    }

    public function test_a_started_quiz_cannot_be_deleted(): void
    {
        $quiz = $this->quiz();
        $this->startAttempt($quiz);

        $this->actingAs($this->moderator)->deleteJson("/api/v1/quizzes/{$quiz->id}")->assertUnprocessable();

        $this->assertModelExists($quiz);
    }

    public function test_status_follows_the_window(): void
    {
        $quiz = $this->quiz([
            'opens_at' => now()->subHour(),
            'closes_at' => now()->addHour(),
        ]);

        $this->assertSame('scheduled', $quiz->status(now()->subHours(2)));
        $this->assertSame('open', $quiz->status());
        $this->assertSame('closed', $quiz->status(now()->addHours(2)));
    }

    public function test_question_sets_can_be_filtered_by_job_role(): void
    {
        $otherRole = JobRole::factory()->create(['directorate_id' => $this->directorate->id]);
        GeneratedSet::factory()->create(['job_role_id' => $otherRole->id]);

        $this->actingAs($this->moderator)
            ->getJson("/api/v1/question-sets?job_role_id={$this->jobRole->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $this->set->id);
    }
}
