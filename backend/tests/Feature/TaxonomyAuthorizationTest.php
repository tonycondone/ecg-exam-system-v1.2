<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Directorate;
use App\Models\JobRole;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Regression tests for the missing authorization on taxonomy CRUD (H1):
 * the subject/job-role controllers ran with `auth:sanctum` only, so
 * any signed-in account could create, edit and delete the structure. Only IT
 * admins may change it; admins and superadmins only read it.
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

    private function examiner(): User
    {
        return User::factory()->create([
            'role' => UserRole::Examiner,
            'directorate_id' => $this->directorate->id,
        ]);
    }

    private function jobRole(): JobRole
    {
        return JobRole::factory()->create(['directorate_id' => $this->directorate->id]);
    }

    public function test_admin_cannot_create_a_subject(): void
    {
        $response = $this->actingAs($this->examiner())->postJson('/api/v1/subjects', [
            'job_role_id' => $this->jobRole()->id,
            'name' => 'Sneaky subject',
        ]);

        $response->assertStatus(403);
        $this->assertDatabaseMissing('subjects', ['name' => 'Sneaky subject']);
    }

    public function test_admin_cannot_update_or_delete_a_subject(): void
    {
        $subject = Subject::factory()->create(['job_role_id' => $this->jobRole()->id]);
        $admin = $this->examiner();

        $this->actingAs($admin)
            ->putJson("/api/v1/subjects/{$subject->id}", ['name' => 'Hijacked subject'])
            ->assertStatus(403);

        $this->actingAs($admin)->deleteJson("/api/v1/subjects/{$subject->id}")->assertStatus(403);

        $this->assertDatabaseHas('subjects', ['id' => $subject->id, 'name' => $subject->name]);
    }

    public function test_programs_topics_and_cohorts_no_longer_exist(): void
    {
        $itAdmin = User::factory()->superadmin()->create();

        foreach (['programs', 'topics', 'cohorts'] as $removed) {
            $this->actingAs($itAdmin)->getJson("/api/v1/{$removed}")->assertNotFound();
        }
    }

    public function test_admin_cannot_create_a_job_role(): void
    {
        $response = $this->actingAs($this->examiner())
            ->postJson("/api/v1/directorates/{$this->directorate->id}/roles", ['name' => 'Sneaky role']);

        $response->assertStatus(403);
        $this->assertDatabaseMissing('job_roles', ['name' => 'Sneaky role']);
    }

    public function test_it_admin_can_manage_the_taxonomy(): void
    {
        $itAdmin = User::factory()->superadmin()->create();

        $subject = Subject::factory()->create(['job_role_id' => $this->jobRole()->id]);

        $create = $this->actingAs($itAdmin)->postJson('/api/v1/subjects', [
            'job_role_id' => $subject->job_role_id,
            'name' => 'Approved subject',
        ]);
        $create->assertStatus(201)->assertJsonPath('data.job_role_id', $subject->job_role_id);

        $update = $this->actingAs($itAdmin)
            ->putJson("/api/v1/subjects/{$subject->id}", ['name' => 'Renamed subject']);
        $update->assertOk();
    }

    public function test_job_role_names_are_unique_within_a_directorate(): void
    {
        $itAdmin = User::factory()->superadmin()->create();
        JobRole::factory()->create(['directorate_id' => $this->directorate->id, 'name' => 'Lineman']);

        $this->actingAs($itAdmin)
            ->postJson("/api/v1/directorates/{$this->directorate->id}/roles", ['name' => 'Lineman'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['name' => 'Lineman already exists in this directorate.']);

        // Another directorate may have its own Lineman.
        $other = Directorate::factory()->create();
        $this->actingAs($itAdmin)
            ->postJson("/api/v1/directorates/{$other->id}/roles", ['name' => 'Lineman'])
            ->assertCreated();
    }

    public function test_subject_names_are_unique_within_a_job_role(): void
    {
        $itAdmin = User::factory()->superadmin()->create();
        $role = $this->jobRole();
        Subject::factory()->create(['job_role_id' => $role->id, 'name' => 'Safety']);

        $this->actingAs($itAdmin)
            ->postJson('/api/v1/subjects', ['job_role_id' => $role->id, 'name' => 'Safety'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['name' => 'Safety already exists in this job role.']);

        $this->actingAs($itAdmin)
            ->postJson('/api/v1/subjects', ['job_role_id' => $this->jobRole()->id, 'name' => 'Safety'])
            ->assertCreated();
    }

    public function test_job_roles_and_subjects_with_questions_cannot_be_deleted(): void
    {
        $itAdmin = User::factory()->superadmin()->create();
        $role = $this->jobRole();
        $subject = Subject::factory()->create(['job_role_id' => $role->id, 'name' => 'Safety']);
        \App\Models\Question::factory()->create([
            'directorate_id' => $this->directorate->id,
            'job_role_id' => $role->id,
            'subject_id' => $subject->id,
        ]);

        $this->actingAs($itAdmin)->deleteJson("/api/v1/subjects/{$subject->id}")
            ->assertStatus(422)
            ->assertJsonPath('message', "Safety has 1 question in the bank, so it can't be deleted.");
        $this->actingAs($itAdmin)->deleteJson("/api/v1/directorates/{$this->directorate->id}/roles/{$role->id}")
            ->assertStatus(422);

        $this->assertDatabaseHas('subjects', ['id' => $subject->id]);
        $this->assertDatabaseHas('job_roles', ['id' => $role->id]);
    }

    public function test_staff_can_still_read_the_taxonomy(): void
    {
        $admin = User::factory()->create([
            'role' => UserRole::Examiner,
            'directorate_id' => $this->directorate->id,
        ]);

        $this->actingAs($admin)->getJson('/api/v1/subjects')->assertOk();
        $this->actingAs($admin)
            ->getJson("/api/v1/directorates/{$this->directorate->id}/roles")
            ->assertOk();
    }

    public function test_job_role_from_another_directorate_is_not_reachable_via_nested_route(): void
    {
        $otherDirectorate = Directorate::factory()->create();
        $foreignRole = JobRole::factory()->create(['directorate_id' => $otherDirectorate->id]);

        $itAdmin = User::factory()->superadmin()->create();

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
