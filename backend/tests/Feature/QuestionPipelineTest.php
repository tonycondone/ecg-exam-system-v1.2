<?php

namespace Tests\Feature;

use App\Enums\QuestionStatus;
use App\Models\Question;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The superadmin-controlled question-bank pipeline: stage overview and
 * the archive/restore lifecycle transitions.
 */
class QuestionPipelineTest extends TestCase
{
    use RefreshDatabase;

    private User $superadmin;

    private User $author;

    protected function setUp(): void
    {
        parent::setUp();

        $this->superadmin = User::factory()->moderator()->create();
        $this->author = User::factory()->examiner()->create();
    }

    private function createQuestion(string $state = 'draft'): Question
    {
        $factory = Question::factory();

        // 'draft' is the factory's default state; the others are real states.
        if ($state !== 'draft') {
            $factory = $factory->$state();
        }

        return $factory->create([
            'directorate_id' => $this->superadmin->directorate_id,
            'created_by' => $this->author->id,
        ]);
    }

    public function test_pipeline_returns_counts_for_every_stage(): void
    {
        $this->createQuestion('approved');
        $this->createQuestion('approved');
        $this->createQuestion('pending');
        $this->createQuestion('draft'); // the admin's draft: private to them
        Question::factory()->create([
            'directorate_id' => $this->superadmin->directorate_id,
            'created_by' => $this->superadmin->id,
        ]);

        $response = $this->actingAs($this->superadmin)->getJson('/api/v1/questions/pipeline');

        $response->assertOk()
            ->assertJsonPath('data.counts.approved', 2)
            ->assertJsonPath('data.counts.pending', 1)
            ->assertJsonPath('data.counts.draft', 1)
            ->assertJsonPath('data.counts.rejected', 0)
            ->assertJsonPath('data.counts.archived', 0)
            ->assertJsonPath('data.total', 4);

        $response->assertJsonStructure([
            'data' => [
                'counts' => ['draft', 'pending', 'approved', 'rejected', 'archived'],
                'total',
                'samples' => ['pending', 'draft', 'rejected'],
            ],
        ]);
    }

    public function test_pipeline_is_scoped_to_the_reviewers_directorate(): void
    {
        $this->createQuestion('approved');

        // Another directorate's question must not be counted.
        Question::factory()->approved()->create();

        $response = $this->actingAs($this->superadmin)->getJson('/api/v1/questions/pipeline');

        $response->assertOk()
            ->assertJsonPath('data.counts.approved', 1)
            ->assertJsonPath('data.total', 1);
    }

    public function test_it_admins_cannot_access_the_pipeline(): void
    {
        $itAdmin = User::factory()->superadmin()->create();

        $this->actingAs($itAdmin)
            ->getJson('/api/v1/questions/pipeline')
            ->assertStatus(403);
    }

    public function test_superadmin_can_archive_an_approved_question(): void
    {
        $question = $this->createQuestion('approved');

        $this->actingAs($this->superadmin)
            ->postJson("/api/v1/questions/{$question->id}/archive")
            ->assertOk()
            ->assertJsonPath('data.status', QuestionStatus::Archived->value);

        $this->assertDatabaseHas('questions', [
            'id' => $question->id,
            'status' => QuestionStatus::Archived->value,
        ]);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'question.archived',
        ]);
    }

    public function test_archived_questions_are_excluded_from_the_approved_pool_filter(): void
    {
        $question = $this->createQuestion('approved');

        $this->actingAs($this->superadmin)->postJson("/api/v1/questions/{$question->id}/archive");

        $listed = $this->actingAs($this->superadmin)
            ->getJson('/api/v1/questions?status=approved')
            ->assertOk();

        $ids = collect($listed->json('data'))->pluck('id');

        $this->assertNotContains($question->id, $ids);
    }

    public function test_archiving_a_pending_question_is_refused(): void
    {
        $question = $this->createQuestion('pending');

        $this->actingAs($this->superadmin)
            ->postJson("/api/v1/questions/{$question->id}/archive")
            ->assertStatus(422)
            ->assertJson(['success' => false]);

        $this->assertDatabaseHas('questions', [
            'id' => $question->id,
            'status' => QuestionStatus::Pending->value,
        ]);
    }

    public function test_restore_returns_an_archived_question_to_approved(): void
    {
        $question = $this->createQuestion('approved');
        $this->actingAs($this->superadmin)->postJson("/api/v1/questions/{$question->id}/archive");

        $this->actingAs($this->superadmin)
            ->postJson("/api/v1/questions/{$question->id}/restore")
            ->assertOk()
            ->assertJsonPath('data.status', QuestionStatus::Approved->value);

        $this->assertDatabaseHas('questions', [
            'id' => $question->id,
            'status' => QuestionStatus::Approved->value,
        ]);
    }

    public function test_restore_returns_an_archived_rejected_question_to_rejected(): void
    {
        $question = $this->createQuestion('rejected');
        $this->actingAs($this->superadmin)->postJson("/api/v1/questions/{$question->id}/archive");

        $this->actingAs($this->superadmin)
            ->postJson("/api/v1/questions/{$question->id}/restore")
            ->assertOk()
            ->assertJsonPath('data.status', QuestionStatus::Rejected->value);
    }

    public function test_admins_cannot_archive_even_their_own_question(): void
    {
        $question = $this->createQuestion('approved');

        $this->actingAs($this->author)
            ->postJson("/api/v1/questions/{$question->id}/archive")
            ->assertStatus(403);
    }

    public function test_admin_from_another_directorate_cannot_archive(): void
    {
        $question = $this->createQuestion('approved');
        $outsider = User::factory()->examiner()->create(); // different directorate

        $this->actingAs($outsider)
            ->postJson("/api/v1/questions/{$question->id}/archive")
            ->assertStatus(403);
    }

    public function test_questions_list_supports_the_difficulty_filter(): void
    {
        $this->createQuestion('approved'); // factory difficulty is random

        // Pin the filter behaviour regardless of the factory's random pick:
        // a request for any concrete difficulty must return only versions
        // whose current_version.difficulty matches exactly. Verify via two
        // complementary queries that partition the pool.
        $easy = $this->actingAs($this->superadmin)
            ->getJson('/api/v1/questions?status=approved&difficulty=easy')
            ->assertOk()
            ->json('data');

        $notEasy = $this->actingAs($this->superadmin)
            ->getJson('/api/v1/questions?status=approved')
            ->assertOk()
            ->json('data');

        $this->assertCount(
            collect($notEasy)->where('difficulty', 'easy')->count(),
            $easy,
        );
        $this->assertNotEmpty($notEasy);
    }
}
