<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Directorate;
use App\Models\ExamBlueprint;
use App\Models\JobRole;
use App\Models\Question;
use App\Models\Subject;
use App\Models\Topic;
use App\Models\TrainingProgram;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExamBlueprintValidationTest extends TestCase
{
    use RefreshDatabase;

    public function test_blueprint_validation_reports_shortfall_when_pool_is_insufficient(): void
    {
        $directorate = Directorate::factory()->create();
        $jobRole = JobRole::factory()->create(['directorate_id' => $directorate->id]);
        $program = TrainingProgram::factory()->create(['directorate_id' => $directorate->id]);
        $subject = Subject::factory()->create(['training_program_id' => $program->id]);
        $topic = Topic::factory()->create(['subject_id' => $subject->id]);

        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'directorate_id' => $directorate->id,
        ]);

        // Only 2 approved questions exist for this subject...
        Question::factory()->approved()->count(2)->create([
            'directorate_id' => $directorate->id,
            'job_role_id' => $jobRole->id,
            'training_program_id' => $program->id,
            'subject_id' => $subject->id,
            'topic_id' => $topic->id,
        ]);

        // ...but the blueprint demands 10 questions from that subject.
        $blueprint = ExamBlueprint::create([
            'exam_id' => null,
            'name' => 'Shortfall blueprint',
            'directorate_id' => $directorate->id,
            'total_questions' => 10,
            'config' => [
                'subjects' => [
                    ['subject_id' => $subject->id, 'count' => 10],
                ],
            ],
        ]);

        $response = $this->actingAs($admin)
            ->postJson("/api/v1/exam-blueprints/{$blueprint->id}/validate", [
                'training_program_id' => $program->id,
            ]);

        $response->assertOk()
            ->assertJsonPath('data.sufficient', false)
            ->assertJsonPath('data.shortfalls.0.subject_id', $subject->id)
            ->assertJsonPath('data.shortfalls.0.required', 10)
            ->assertJsonPath('data.shortfalls.0.available', 2)
            ->assertJsonPath('data.shortfalls.0.shortfall', 8);
    }

    public function test_blueprint_validation_passes_when_pool_is_sufficient(): void
    {
        $directorate = Directorate::factory()->create();
        $jobRole = JobRole::factory()->create(['directorate_id' => $directorate->id]);
        $program = TrainingProgram::factory()->create(['directorate_id' => $directorate->id]);
        $subject = Subject::factory()->create(['training_program_id' => $program->id]);
        $topic = Topic::factory()->create(['subject_id' => $subject->id]);

        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'directorate_id' => $directorate->id,
        ]);

        Question::factory()->approved()->count(5)->create([
            'directorate_id' => $directorate->id,
            'job_role_id' => $jobRole->id,
            'training_program_id' => $program->id,
            'subject_id' => $subject->id,
            'topic_id' => $topic->id,
        ]);

        $blueprint = ExamBlueprint::create([
            'exam_id' => null,
            'name' => 'Sufficient blueprint',
            'directorate_id' => $directorate->id,
            'total_questions' => 5,
            'config' => [
                'subjects' => [
                    ['subject_id' => $subject->id, 'count' => 5],
                ],
            ],
        ]);

        $response = $this->actingAs($admin)
            ->postJson("/api/v1/exam-blueprints/{$blueprint->id}/validate", [
                'training_program_id' => $program->id,
            ]);

        $response->assertOk()
            ->assertJsonPath('data.sufficient', true)
            ->assertJsonPath('data.shortfalls', []);
    }

    public function test_generating_from_an_insufficient_blueprint_returns_422(): void
    {
        $directorate = Directorate::factory()->create();
        $jobRole = JobRole::factory()->create(['directorate_id' => $directorate->id]);
        $program = TrainingProgram::factory()->create(['directorate_id' => $directorate->id]);
        $subject = Subject::factory()->create(['training_program_id' => $program->id]);
        $topic = Topic::factory()->create(['subject_id' => $subject->id]);

        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'directorate_id' => $directorate->id,
        ]);

        Question::factory()->approved()->count(1)->create([
            'directorate_id' => $directorate->id,
            'job_role_id' => $jobRole->id,
            'training_program_id' => $program->id,
            'subject_id' => $subject->id,
            'topic_id' => $topic->id,
        ]);

        $blueprint = ExamBlueprint::create([
            'exam_id' => null,
            'name' => 'Sufficient blueprint',
            'directorate_id' => $directorate->id,
            'total_questions' => 5,
            'config' => [
                'subjects' => [
                    ['subject_id' => $subject->id, 'count' => 5],
                ],
            ],
        ]);

        $exam = \App\Models\Exam::create([
            'training_program_id' => $program->id,
            'name' => 'Test Exam',
            'duration_minutes' => 60,
            'pass_mark' => 50,
            'status' => 'draft',
            'created_by' => $admin->id,
        ]);

        $response = $this->actingAs($admin)
            ->postJson("/api/v1/exam-blueprints/{$blueprint->id}/generate", [
                'exam_id' => $exam->id,
            ]);

        $response->assertStatus(422)
            ->assertJson(['success' => false]);
    }
}
