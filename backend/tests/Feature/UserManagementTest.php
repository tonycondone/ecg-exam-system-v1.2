<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Directorate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_candidate_cannot_escalate_their_own_role(): void
    {
        $candidate = User::factory()->create(['role' => UserRole::Candidate]);

        $response = $this->actingAs($candidate)
            ->putJson("/api/v1/users/{$candidate->id}", ['role' => 'superadmin']);

        // Rejected by validation (role is prohibited for non it-admins) and,
        // critically, the role must not have changed in the database.
        $response->assertStatus(422)
            ->assertJson(['success' => false])
            ->assertJsonValidationErrors(['role']);

        $this->assertDatabaseHas('users', [
            'id' => $candidate->id,
            'role' => UserRole::Candidate->value,
        ]);
    }

    public function test_candidate_cannot_change_their_own_directorate_or_status(): void
    {
        $otherDirectorate = Directorate::factory()->create();
        $candidate = User::factory()->create([
            'role' => UserRole::Candidate,
            'directorate_id' => null,
            'status' => 'active',
        ]);

        $response = $this->actingAs($candidate)->putJson("/api/v1/users/{$candidate->id}", [
            'directorate_id' => $otherDirectorate->id,
            'status' => 'inactive',
        ]);

        $response->assertStatus(422)->assertJsonValidationErrors(['directorate_id', 'status']);

        $this->assertDatabaseHas('users', [
            'id' => $candidate->id,
            'directorate_id' => null,
            'status' => 'active',
        ]);
    }

    public function test_candidate_cannot_change_role_of_another_user(): void
    {
        $victim = User::factory()->create(['role' => UserRole::Candidate]);
        $attacker = User::factory()->create(['role' => UserRole::Candidate]);

        $response = $this->actingAs($attacker)
            ->putJson("/api/v1/users/{$victim->id}", ['role' => 'it-admin']);

        // UserPolicy::update() only permits self-service edits for
        // non-it-admins, so this must be refused outright (403).
        $response->assertStatus(403);

        $this->assertDatabaseHas('users', [
            'id' => $victim->id,
            'role' => UserRole::Candidate->value,
        ]);
    }

    public function test_it_admin_can_change_a_users_role(): void
    {
        $itAdmin = User::factory()->itAdmin()->create();
        $target = User::factory()->create(['role' => UserRole::Candidate]);

        $response = $this->actingAs($itAdmin)
            ->putJson("/api/v1/users/{$target->id}", ['role' => 'superadmin']);

        $response->assertOk()->assertJsonPath('data.role', 'superadmin');

        $this->assertDatabaseHas('users', [
            'id' => $target->id,
            'role' => UserRole::Superadmin->value,
        ]);
    }

    public function test_user_can_still_update_their_own_profile_details(): void
    {
        $user = User::factory()->create([
            'role' => UserRole::Candidate,
            'name' => 'Old Name',
        ]);

        $response = $this->actingAs($user)->putJson("/api/v1/users/{$user->id}", [
            'name' => 'New Name',
            'email' => 'new-profile@ecg-exam.local',
        ]);

        $response->assertOk()->assertJsonPath('data.name', 'New Name');

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'name' => 'New Name',
            'email' => 'new-profile@ecg-exam.local',
        ]);
    }
}
