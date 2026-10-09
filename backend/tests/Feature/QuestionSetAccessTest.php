<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Directorate;
use App\Models\GeneratedSet;
use App\Models\GeneratedSetQuestion;
use App\Models\JobRole;
use App\Models\Question;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Regression tests for the question-set answer-key leak (C3):
 *  - the endpoints had no authorization at all, so any authenticated user
 *    (including candidates) could list and read generated sets, and
 *  - `show` serialized the nested QuestionVersion model raw, exposing
 *    `correct_answer` / `explanation` to callers.
 */
class QuestionSetAccessTest extends TestCase
{
    use RefreshDatabase;

    private Directorate $directorate;

    private JobRole $jobRole;

    private GeneratedSet $set;

    protected function setUp(): void
    {
        parent::setUp();

        $this->directorate = Directorate::factory()->create();
        $this->jobRole = JobRole::factory()->create(['directorate_id' => $this->directorate->id]);

        $question = Question::factory()->approved()->create([
            'directorate_id' => $this->directorate->id,
            'job_role_id' => $this->jobRole->id,
        ]);

        $this->set = GeneratedSet::create([
            'directorate_id' => $this->directorate->id,
            'job_role_id' => $this->jobRole->id,
            'generated_by' => User::factory()->create(['role' => UserRole::Superadmin])->id,
            'question_count' => 1,
            'generated_at' => now(),
        ]);

        GeneratedSetQuestion::create([
            'generated_set_id' => $this->set->id,
            'question_id' => $question->id,
            'question_version_id' => $question->current_version_id,
            'position' => 1,
        ]);
    }

    public function test_candidate_cannot_list_question_sets(): void
    {
        $candidate = User::factory()->create(['role' => UserRole::Candidate]);

        $response = $this->actingAs($candidate)->getJson('/api/v1/question-sets');

        $response->assertStatus(403)->assertJson(['success' => false]);
    }

    public function test_candidate_cannot_read_a_question_set(): void
    {
        $candidate = User::factory()->create([
            'role' => UserRole::Candidate,
            'directorate_id' => $this->directorate->id,
        ]);

        $response = $this->actingAs($candidate)->getJson("/api/v1/question-sets/{$this->set->id}");

        $response->assertStatus(403)->assertJson(['success' => false]);
    }

    public function test_admin_can_read_a_question_set_without_the_answer_key(): void
    {
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'directorate_id' => $this->directorate->id,
        ]);

        $response = $this->actingAs($admin)->getJson("/api/v1/question-sets/{$this->set->id}");

        $response->assertOk()->assertJsonPath('data.id', $this->set->id);

        $questionText = $response->json('data.questions.0.question_text');
        $this->assertIsString($questionText);
        $this->assertNotSame('', $questionText);

        // The answer key and rationale must never appear anywhere in the payload.
        $response->assertJsonMissingPath('data.questions.0.correct_answer');
        $response->assertJsonMissingPath('data.questions.0.explanation');
        $this->assertStringNotContainsString('correct_answer', $response->getContent());
    }

    public function test_admin_from_another_directorate_cannot_read_the_set(): void
    {
        $outsider = User::factory()->create([
            'role' => UserRole::Admin,
            'directorate_id' => Directorate::factory()->create()->id,
        ]);

        $response = $this->actingAs($outsider)->getJson("/api/v1/question-sets/{$this->set->id}");

        $response->assertStatus(403);
    }

    public function test_it_admin_can_read_any_question_set(): void
    {
        $itAdmin = User::factory()->itAdmin()->create();

        $response = $this->actingAs($itAdmin)->getJson("/api/v1/question-sets/{$this->set->id}");

        $response->assertOk()->assertJsonPath('data.id', $this->set->id);
    }
}
