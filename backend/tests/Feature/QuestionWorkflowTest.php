<?php

namespace Tests\Feature;

use App\Enums\QuestionStatus;
use App\Enums\UserRole;
use App\Models\Directorate;
use App\Models\JobRole;
use App\Models\Question;
use App\Models\Subject;
use App\Models\Topic;
use App\Models\TrainingProgram;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class QuestionWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private Directorate $directorate;

    private JobRole $jobRole;

    private TrainingProgram $program;

    private Subject $subject;

    private Topic $topic;

    protected function setUp(): void
    {
        parent::setUp();

        $this->directorate = Directorate::factory()->create();
        $this->jobRole = JobRole::factory()->create(['directorate_id' => $this->directorate->id]);
        $this->program = TrainingProgram::factory()->create(['directorate_id' => $this->directorate->id]);
        $this->subject = Subject::factory()->create(['training_program_id' => $this->program->id]);
        $this->topic = Topic::factory()->create(['subject_id' => $this->subject->id]);
    }

    private function questionPayload(): array
    {
        return [
            'directorate_id' => $this->directorate->id,
            'job_role_id' => $this->jobRole->id,
            'training_program_id' => $this->program->id,
            'subject_id' => $this->subject->id,
            'topic_id' => $this->topic->id,
            'question_text' => 'What does ECG stand for in this context?',
            'question_type' => 'mcq',
            'options' => [
                ['key' => 'A', 'text' => 'Electricity Company of Ghana'],
                ['key' => 'B', 'text' => 'Electro Cardiogram'],
            ],
            'correct_answer' => 'A',
            'marks' => 2,
            'difficulty' => 'medium',
        ];
    }

    public function test_admin_can_create_and_submit_a_question_then_superadmin_approves_it(): void
    {
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'directorate_id' => $this->directorate->id,
        ]);

        $superadmin = User::factory()->create([
            'role' => UserRole::Superadmin,
            'directorate_id' => $this->directorate->id,
        ]);

        // 1. Admin creates the question (draft).
        $createResponse = $this->actingAs($admin)
            ->postJson('/api/v1/questions', $this->questionPayload());

        $createResponse->assertStatus(201)
            ->assertJsonPath('data.status', QuestionStatus::Draft->value);

        $questionId = $createResponse->json('data.id');

        // 2. Admin submits it for review.
        $submitResponse = $this->actingAs($admin)
            ->postJson("/api/v1/questions/{$questionId}/submit");

        $submitResponse->assertOk()
            ->assertJsonPath('data.status', QuestionStatus::Pending->value);

        // 3. Superadmin (same directorate) approves it.
        $approveResponse = $this->actingAs($superadmin)
            ->postJson("/api/v1/questions/{$questionId}/approve", ['comment' => 'Looks good.']);

        $approveResponse->assertOk()
            ->assertJsonPath('data.status', QuestionStatus::Approved->value);

        $this->assertDatabaseHas('questions', [
            'id' => $questionId,
            'status' => QuestionStatus::Approved->value,
        ]);

        $this->assertDatabaseHas('approvals', [
            'question_id' => $questionId,
            'reviewer_id' => $superadmin->id,
            'decision' => 'approved',
        ]);
    }

    public function test_superadmin_can_reject_a_pending_question_with_comment(): void
    {
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'directorate_id' => $this->directorate->id,
        ]);
        $superadmin = User::factory()->create([
            'role' => UserRole::Superadmin,
            'directorate_id' => $this->directorate->id,
        ]);

        $question = Question::factory()->pending()->create([
            'directorate_id' => $this->directorate->id,
            'job_role_id' => $this->jobRole->id,
            'training_program_id' => $this->program->id,
            'subject_id' => $this->subject->id,
            'topic_id' => $this->topic->id,
            'created_by' => $admin->id,
        ]);

        $response = $this->actingAs($superadmin)
            ->postJson("/api/v1/questions/{$question->id}/reject", [
                'comment' => 'Needs clearer wording.',
            ]);

        $response->assertOk()->assertJsonPath('data.status', QuestionStatus::Rejected->value);

        $this->assertDatabaseHas('approvals', [
            'question_id' => $question->id,
            'decision' => 'rejected',
            'comment' => 'Needs clearer wording.',
        ]);
    }

    public function test_rejecting_a_question_without_a_comment_fails_validation(): void
    {
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'directorate_id' => $this->directorate->id,
        ]);
        $superadmin = User::factory()->create([
            'role' => UserRole::Superadmin,
            'directorate_id' => $this->directorate->id,
        ]);

        $question = Question::factory()->pending()->create([
            'directorate_id' => $this->directorate->id,
            'job_role_id' => $this->jobRole->id,
            'training_program_id' => $this->program->id,
            'subject_id' => $this->subject->id,
            'topic_id' => $this->topic->id,
            'created_by' => $admin->id,
        ]);

        $response = $this->actingAs($superadmin)
            ->postJson("/api/v1/questions/{$question->id}/reject", []);

        $response->assertStatus(422)->assertJsonValidationErrors(['comment']);
    }

    public function test_non_superadmin_cannot_approve_a_question(): void
    {
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'directorate_id' => $this->directorate->id,
        ]);

        $question = Question::factory()->pending()->create([
            'directorate_id' => $this->directorate->id,
            'job_role_id' => $this->jobRole->id,
            'training_program_id' => $this->program->id,
            'subject_id' => $this->subject->id,
            'topic_id' => $this->topic->id,
            'created_by' => $admin->id,
        ]);

        $response = $this->actingAs($admin)
            ->postJson("/api/v1/questions/{$question->id}/approve");

        $response->assertStatus(403)
            ->assertJson(['success' => false]);
    }

    public function test_candidate_cannot_create_a_question(): void
    {
        $candidate = User::factory()->create(['role' => UserRole::Candidate]);

        $response = $this->actingAs($candidate)
            ->postJson('/api/v1/questions', $this->questionPayload());

        $response->assertStatus(403);
    }

    public function test_candidate_cannot_read_a_question_even_in_their_own_directorate(): void
    {
        // QuestionPolicy::view() only compared directorate_id, so a candidate
        // could fetch a question (and with it correct_answer/explanation) for
        // every question in their directorate.
        $candidate = User::factory()->create([
            'role' => UserRole::Candidate,
            'directorate_id' => $this->directorate->id,
        ]);

        $question = Question::factory()->approved()->create([
            'directorate_id' => $this->directorate->id,
            'job_role_id' => $this->jobRole->id,
            'training_program_id' => $this->program->id,
            'subject_id' => $this->subject->id,
            'topic_id' => $this->topic->id,
        ]);

        $response = $this->actingAs($candidate)->getJson("/api/v1/questions/{$question->id}");

        $response->assertStatus(403)->assertJson(['success' => false]);
        $this->assertStringNotContainsString('correct_answer', $response->getContent());
    }

    public function test_candidate_cannot_list_questions(): void
    {
        $candidate = User::factory()->create([
            'role' => UserRole::Candidate,
            'directorate_id' => $this->directorate->id,
        ]);

        $response = $this->actingAs($candidate)->getJson('/api/v1/questions');

        $response->assertStatus(403);
    }

    public function test_admin_in_the_same_directorate_can_read_a_question(): void
    {
        // Guards against over-tightening: reviewers still need the answer key.
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'directorate_id' => $this->directorate->id,
        ]);

        $question = Question::factory()->approved()->create([
            'directorate_id' => $this->directorate->id,
            'job_role_id' => $this->jobRole->id,
            'training_program_id' => $this->program->id,
            'subject_id' => $this->subject->id,
            'topic_id' => $this->topic->id,
        ]);

        $response = $this->actingAs($admin)->getJson("/api/v1/questions/{$question->id}");

        $response->assertOk()
            ->assertJsonPath('data.id', $question->id)
            ->assertJsonPath('data.current_version.correct_answer', 'A');
    }
}
