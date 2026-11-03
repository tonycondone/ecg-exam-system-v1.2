<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Department;
use App\Models\Directorate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Departments are the sub-units inside a directorate; admins (and up) may
 * manage them; admins and superadmins must not. Mirrors the house
 * style of TaxonomyAuthorizationTest / UserManagementTest.
 */
class DepartmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_admin_can_create_a_department_for_a_directorate(): void
    {
        $itAdmin = User::factory()->superadmin()->create();
        $directorate = Directorate::factory()->create();

        $response = $this->actingAs($itAdmin)->postJson('/api/v1/departments', [
            'directorate_id' => $directorate->id,
            'name' => 'Substations',
            'code' => 'SUBSTN',
            'description' => 'Substation maintenance department',
            'status' => 'active',
        ]);

        $response->assertStatus(201)
            ->assertJson(['success' => true]);

        $this->assertDatabaseHas('departments', [
            'directorate_id' => $directorate->id,
            'name' => 'Substations',
            'code' => 'SUBSTN',
        ]);
    }

    public function test_admins_cannot_create_a_department(): void
    {
        $directorate = Directorate::factory()->create();
        $admin = User::factory()->create([
            'role' => UserRole::Examiner,
            'directorate_id' => $directorate->id,
        ]);

        $response = $this->actingAs($admin)->postJson('/api/v1/departments', [
            'directorate_id' => $directorate->id,
            'name' => 'Adjacency Testing',
            'code' => 'ADJ',
        ]);

        // Organisation structure is IT admin work.
        $response->assertStatus(403);
    }

    public function test_superadmins_cannot_create_a_department(): void
    {
        $directorate = Directorate::factory()->create();
        $superadmin = User::factory()->create(['role' => UserRole::Moderator, 'directorate_id' => $directorate->id]);

        $response = $this->actingAs($superadmin)->postJson('/api/v1/departments', [
            'directorate_id' => $directorate->id,
            'name' => 'Sneaky department',
            'code' => 'SNEAK',
        ]);

        $response->assertStatus(403);
        $this->assertDatabaseMissing('departments', ['name' => 'Sneaky department']);
    }

    public function test_create_requires_directorate_name_and_unique_code(): void
    {
        $itAdmin = User::factory()->superadmin()->create();

        Department::factory()->create(['code' => 'TAKEN']);

        $response = $this->actingAs($itAdmin)->postJson('/api/v1/departments', [
            'name' => 'No directorate given',
            'code' => 'TAKEN',
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['directorate_id', 'code']);
    }

    public function test_it_admin_can_update_a_department(): void
    {
        $itAdmin = User::factory()->superadmin()->create();
        $department = Department::factory()->create(['name' => 'Old name']);

        $response = $this->actingAs($itAdmin)
            ->putJson("/api/v1/departments/{$department->id}", ['name' => 'New name']);

        $response->assertOk();
        $this->assertDatabaseHas('departments', [
            'id' => $department->id,
            'name' => 'New name',
        ]);
    }

    public function test_saving_the_edit_form_keeps_the_department_s_own_code(): void
    {
        $itAdmin = User::factory()->superadmin()->create();
        $department = Department::factory()->create(['name' => 'Old name', 'code' => 'SUBSTN']);

        // The edit form sends every field, including the unchanged code.
        $this->actingAs($itAdmin)
            ->putJson("/api/v1/departments/{$department->id}", [
                'directorate_id' => $department->directorate_id,
                'name' => 'New name',
                'code' => 'SUBSTN',
                'description' => null,
            ])
            ->assertOk();

        $this->assertDatabaseHas('departments', ['id' => $department->id, 'name' => 'New name', 'code' => 'SUBSTN']);
    }

    public function test_a_department_cannot_take_another_department_s_code(): void
    {
        $itAdmin = User::factory()->superadmin()->create();
        Department::factory()->create(['code' => 'SUBSTN']);
        $department = Department::factory()->create(['code' => 'LINES']);

        $this->actingAs($itAdmin)
            ->putJson("/api/v1/departments/{$department->id}", ['code' => 'SUBSTN'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['code']);
    }

    public function test_admins_cannot_delete_a_department(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Examiner]);
        $department = Department::factory()->create();

        $response = $this->actingAs($admin)
            ->deleteJson("/api/v1/departments/{$department->id}");

        $response->assertStatus(403);
        $this->assertDatabaseHas('departments', ['id' => $department->id]);
    }

    public function test_it_admin_can_delete_a_department(): void
    {
        $itAdmin = User::factory()->superadmin()->create();
        $department = Department::factory()->create();

        $response = $this->actingAs($itAdmin)
            ->deleteJson("/api/v1/departments/{$department->id}");

        $response->assertOk();
        $this->assertDatabaseMissing('departments', ['id' => $department->id]);
    }

    public function test_unauthenticated_requests_are_rejected(): void
    {
        $this->getJson('/api/v1/departments')->assertStatus(401);
        $this->postJson('/api/v1/departments', ['name' => 'x'])->assertStatus(401);
    }
}
