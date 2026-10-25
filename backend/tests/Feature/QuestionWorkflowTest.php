<?php

namespace Tests\Feature;

use App\Enums\QuestionStatus;
use App\Enums\UserRole;
use App\Models\Directorate;
use App\Models\JobRole;
use App\Models\Question;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class QuestionWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private Directorate $directorate;

    private JobRole $jobRole;

    private Subject $subject;

    protected function setUp(): void
    {
        parent::setUp();

        $this->directorate = Directorate::factory()->create();
        $this->jobRole = JobRole::factory()->create(['directorate_id' => $this->directorate->id]);
        $this->subject = Subject::factory()->create(['job_role_id' => $this->jobRole->id]);
    }

    private function questionPayload(): array
    {
        return [
            'directorate_id' => $this->directorate->id,
            'job_role_id' => $this->jobRole->id,
            'subject_id' => $this->subject->id,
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
            'role' => UserRole::Examiner,
            'directorate_id' => $this->directorate->id,
        ]);

        $superadmin = User::factory()->create([
            'role' => UserRole::Moderator,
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

    public function test_saving_without_changes_keeps_the_current_version(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Examiner, 'directorate_id' => $this->directorate->id]);
        $id = $this->actingAs($admin)->postJson('/api/v1/questions', $this->questionPayload())->json('data.id');

        // The editor sends the form back as loaded (empty explanation as "").
        $unchanged = [...$this->questionPayload(), 'explanation' => ''];
        $this->actingAs($admin)->putJson("/api/v1/questions/{$id}", $unchanged)->assertOk();
        $this->actingAs($admin)->putJson("/api/v1/questions/{$id}", $unchanged)->assertOk();

        $question = Question::find($id);
        $this->assertSame(1, $question->versions()->count());
        $this->assertDatabaseMissing('audit_logs', ['action' => 'question.updated', 'entity_id' => $id]);

        // A real change still makes a new version.
        $this->actingAs($admin)->putJson("/api/v1/questions/{$id}", [...$unchanged, 'difficulty' => 'hard'])->assertOk();
        $this->assertSame(2, $question->versions()->count());
    }

    public function test_superadmin_can_reject_a_pending_question_with_comment(): void
    {
        $admin = User::factory()->create([
            'role' => UserRole::Examiner,
            'directorate_id' => $this->directorate->id,
        ]);
        $superadmin = User::factory()->create([
            'role' => UserRole::Moderator,
            'directorate_id' => $this->directorate->id,
        ]);

        $question = Question::factory()->pending()->create([
            'directorate_id' => $this->directorate->id,
            'job_role_id' => $this->jobRole->id,
            'subject_id' => $this->subject->id,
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
            'role' => UserRole::Examiner,
            'directorate_id' => $this->directorate->id,
        ]);
        $superadmin = User::factory()->create([
            'role' => UserRole::Moderator,
            'directorate_id' => $this->directorate->id,
        ]);

        $question = Question::factory()->pending()->create([
            'directorate_id' => $this->directorate->id,
            'job_role_id' => $this->jobRole->id,
            'subject_id' => $this->subject->id,
            'created_by' => $admin->id,
        ]);

        $response = $this->actingAs($superadmin)
            ->postJson("/api/v1/questions/{$question->id}/reject", []);

        $response->assertStatus(422)->assertJsonValidationErrors(['comment']);
    }

    public function test_non_superadmin_cannot_approve_a_question(): void
    {
        $admin = User::factory()->create([
            'role' => UserRole::Examiner,
            'directorate_id' => $this->directorate->id,
        ]);

        $question = Question::factory()->pending()->create([
            'directorate_id' => $this->directorate->id,
            'job_role_id' => $this->jobRole->id,
            'subject_id' => $this->subject->id,
            'created_by' => $admin->id,
        ]);

        $response = $this->actingAs($admin)
            ->postJson("/api/v1/questions/{$question->id}/approve");

        $response->assertStatus(403)
            ->assertJson(['success' => false]);
    }
}
