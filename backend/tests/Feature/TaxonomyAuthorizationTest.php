<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Directorate;
use App\Models\JobRole;
use App\Models\Subject;
use App\Models\Topic;
use App\Models\TrainingProgram;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Regression tests for the missing authorization on taxonomy CRUD (H1):
 * program/subject/topic/job-role controllers ran with `auth:sanctum` only,
 * so candidates could create, edit and delete curriculum structure.
 */
class TaxonomyAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    private Directorate $directorate;

    protected function setUp(): void
    {
        parent::setUp();

        $this->directorate = Directorate::factory()->create();
    }

    private function candidate(): User
    {
        return User::factory()->create([
            'role' => UserRole::Candidate,
            'directorate_id' => $this->directorate->id,
        ]);
    }

    public function test_candidate_cannot_create_a_training_program(): void
    {
        $response = $this->actingAs($this->candidate())->postJson('/api/v1/programs', [
            'directorate_id' => $this->directorate->id,
            'name' => 'Sneaky programme',
        ]);

        $response->assertStatus(403);
        $this->assertDatabaseMissing('training_programs', ['name' => 'Sneaky programme']);
    }

    public function test_candidate_cannot_create_a_subject(): void
    {
        $program = TrainingProgram::factory()->create(['directorate_id' => $this->directorate->id]);

        $response = $this->actingAs($this->candidate())->postJson('/api/v1/subjects', [
            'training_program_id' => $program->id,
            'name' => 'Sneaky subject',
        ]);

        $response->assertStatus(403);
        $this->assertDatabaseMissing('subjects', ['name' => 'Sneaky subject']);
    }

    public function test_candidate_cannot_update_or_delete_a_topic(): void
    {
        $program = TrainingProgram::factory()->create(['directorate_id' => $this->directorate->id]);
        $subject = Subject::factory()->create(['training_program_id' => $program->id]);
        $topic = Topic::factory()->create(['subject_id' => $subject->id]);

        $candidate = $this->candidate();

        $update = $this->actingAs($candidate)
            ->putJson("/api/v1/topics/{$topic->id}", ['name' => 'Hijacked topic']);
        $update->assertStatus(403);

        $delete = $this->actingAs($candidate)->deleteJson("/api/v1/topics/{$topic->id}");
        $delete->assertStatus(403);

        $this->assertDatabaseHas('topics', ['id' => $topic->id]);
    }

    public function test_candidate_cannot_create_a_job_role(): void
    {
        $response = $this->actingAs($this->candidate())
            ->postJson("/api/v1/directorates/{$this->directorate->id}/roles", ['name' => 'Sneaky role']);

        $response->assertStatus(403);
        $this->assertDatabaseMissing('job_roles', ['name' => 'Sneaky role']);
    }

    public function test_it_admin_can_manage_the_taxonomy(): void
    {
        $itAdmin = User::factory()->itAdmin()->create();

        $subject = Subject::factory()
            ->create(['training_program_id' => TrainingProgram::factory()->create(['directorate_id' => $this->directorate->id])->id]);

        $create = $this->actingAs($itAdmin)->postJson('/api/v1/subjects', [
            'training_program_id' => $subject->training_program_id,
            'name' => 'Approved subject',
        ]);
        $create->assertStatus(201);

        $update = $this->actingAs($itAdmin)
            ->putJson("/api/v1/subjects/{$subject->id}", ['name' => 'Renamed subject']);
        $update->assertOk();
    }

    public function test_staff_can_still_read_the_taxonomy(): void
    {
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'directorate_id' => $this->directorate->id,
        ]);

        $this->actingAs($admin)->getJson('/api/v1/subjects')->assertOk();
        $this->actingAs($admin)->getJson('/api/v1/topics')->assertOk();
        $this->actingAs($admin)->getJson('/api/v1/programs')->assertOk();
        $this->actingAs($admin)
            ->getJson("/api/v1/directorates/{$this->directorate->id}/roles")
            ->assertOk();
    }

    public function test_job_role_from_another_directorate_is_not_reachable_via_nested_route(): void
    {
        $otherDirectorate = Directorate::factory()->create();
        $foreignRole = JobRole::factory()->create(['directorate_id' => $otherDirectorate->id]);

        $itAdmin = User::factory()->itAdmin()->create();

        // /directorates/{directorate}/roles/{role} must not address a job role
        // that belongs to a different directorate.
        $this->actingAs($itAdmin)
            ->putJson("/api/v1/directorates/{$this->directorate->id}/roles/{$foreignRole->id}", [
                'name' => 'Cross-directorate rename',
            ])
            ->assertStatus(404);

        $this->actingAs($itAdmin)
            ->deleteJson("/api/v1/directorates/{$this->directorate->id}/roles/{$foreignRole->id}")
            ->assertStatus(404);

        $this->assertDatabaseHas('job_roles', ['id' => $foreignRole->id]);
    }
}
