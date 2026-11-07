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

    public function test_member_cannot_escalate_their_own_role(): void
    {
        $member = User::factory()->create(['role' => UserRole::Examiner]);

        $response = $this->actingAs($member)
            ->putJson("/api/v1/users/{$member->id}", ['role' => 'moderator']);

        // Rejected by validation (role is prohibited for non it-admins) and,
        // critically, the role must not have changed in the database.
        $response->assertStatus(422)
            ->assertJson(['success' => false])
            ->assertJsonValidationErrors(['role']);

        $this->assertDatabaseHas('users', [
            'id' => $member->id,
            'role' => UserRole::Examiner->value,
        ]);
    }

    public function test_member_cannot_change_their_own_directorate_or_status(): void
    {
        $otherDirectorate = Directorate::factory()->create();
        $member = User::factory()->create([
            'role' => UserRole::Examiner,
            'directorate_id' => null,
            'status' => 'active',
        ]);

        $response = $this->actingAs($member)->putJson("/api/v1/users/{$member->id}", [
            'directorate_id' => $otherDirectorate->id,
            'status' => 'inactive',
        ]);

        $response->assertStatus(422)->assertJsonValidationErrors(['directorate_id', 'status']);

        $this->assertDatabaseHas('users', [
            'id' => $member->id,
            'directorate_id' => null,
            'status' => 'active',
        ]);
    }

    public function test_member_cannot_change_role_of_another_user(): void
    {
        $victim = User::factory()->create(['role' => UserRole::Examiner]);
        $attacker = User::factory()->create(['role' => UserRole::Examiner]);

        $response = $this->actingAs($attacker)
            ->putJson("/api/v1/users/{$victim->id}", ['role' => 'superadmin']);

        // UserPolicy::update() only permits self-service edits for
        // non-it-admins, so this must be refused outright (403).
        $response->assertStatus(403);

        $this->assertDatabaseHas('users', [
            'id' => $victim->id,
            'role' => UserRole::Examiner->value,
        ]);
    }

    public function test_it_admin_can_change_a_users_role(): void
    {
        $itAdmin = User::factory()->superadmin()->create();
        $target = User::factory()->create(['role' => UserRole::Examiner]);

        $response = $this->actingAs($itAdmin)
            ->putJson("/api/v1/users/{$target->id}", ['role' => 'moderator']);

        $response->assertOk()->assertJsonPath('data.role', 'moderator');

        $this->assertDatabaseHas('users', [
            'id' => $target->id,
            'role' => UserRole::Moderator->value,
        ]);
    }

    public function test_user_can_still_update_their_own_profile_details(): void
    {
        $user = User::factory()->create([
            'role' => UserRole::Examiner,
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

    public function test_it_admin_can_create_a_user_with_a_staff_id(): void
    {
        $itAdmin = User::factory()->superadmin()->create();

        $response = $this->actingAs($itAdmin)->postJson('/api/v1/users', [
            'name' => 'Ama Mensah',
            'email' => 'ama.mensah@ecg-exam.local',
            'staff_id' => 'ECG-10001',
            'password' => 'SecretPassword1',
            'role' => 'examiner',
            'directorate_id' => Directorate::factory()->create()->id,
        ]);

        $response->assertCreated()->assertJsonPath('data.staff_id', 'ECG-10001');

        $this->assertDatabaseHas('users', [
            'email' => 'ama.mensah@ecg-exam.local',
            'staff_id' => 'ECG-10001',
        ]);
    }

    public function test_the_console_creates_every_role_except_candidate(): void
    {
        $itAdmin = User::factory()->superadmin()->create();
        $directorate = Directorate::factory()->create()->id;
        $new = fn (string $role, string $email) => $this->actingAs($itAdmin)->postJson('/api/v1/users', [
            'name' => "New {$role}",
            'email' => $email,
            'password' => 'SecretPassword1',
            'role' => $role,
            'directorate_id' => $directorate,
        ]);

        $new('examiner', 'examiner@ecg-exam.local')->assertCreated()->assertJsonPath('data.role', 'examiner');
        $new('moderator', 'moderator@ecg-exam.local')->assertCreated()->assertJsonPath('data.role', 'moderator');

        // A Superadmin (IT) never belongs to a directorate, whatever the form sent.
        $new('superadmin', 'it@ecg-exam.local')->assertCreated()
            ->assertJsonPath('data.role', 'superadmin')
            ->assertJsonPath('data.directorate_id', null);
        $new('candidate', 'candidate@ecg-exam.local')->assertStatus(422)->assertJsonValidationErrors(['role']);

        // Neither does an invigilator: they run quizzes in every directorate.
        $new('invigilator', 'invigilator@ecg-exam.local')->assertCreated()
            ->assertJsonPath('data.role', 'invigilator')
            ->assertJsonPath('data.directorate_id', null);
        $this->actingAs($itAdmin)->postJson('/api/v1/users', [
            'name' => 'Lab invigilator', 'email' => 'lab@ecg-exam.local',
            'password' => 'SecretPassword1', 'role' => 'invigilator',
        ])->assertCreated();

        // Changing someone into an invigilator drops their directorate.
        $examiner = User::factory()->examiner()->create();
        $this->actingAs($itAdmin)->putJson("/api/v1/users/{$examiner->id}", ['role' => 'invigilator'])->assertOk();
        $this->assertNull($examiner->fresh()->directorate_id);

        // Examiners and exam moderators each need a directorate.
        $this->actingAs($itAdmin)->postJson('/api/v1/users', [
            'name' => 'No directorate', 'email' => 'nodir@ecg-exam.local',
            'password' => 'SecretPassword1', 'role' => 'moderator',
        ])->assertStatus(422)->assertJsonValidationErrors(['directorate_id']);
    }

    public function test_every_role_has_a_display_name(): void
    {
        $this->assertSame(
            ['Superadmin (IT)', 'Exam Moderator', 'Examiner', 'Invigilator', 'Candidate'],
            array_map(fn (UserRole $role) => $role->label(), UserRole::cases()),
        );
    }

    public function test_staff_id_must_be_unique(): void
    {
        $itAdmin = User::factory()->superadmin()->create();
        User::factory()->create(['staff_id' => 'ECG-10001']);

        $response = $this->actingAs($itAdmin)->postJson('/api/v1/users', [
            'name' => 'Duplicate Staff',
            'email' => 'duplicate@ecg-exam.local',
            'staff_id' => 'ECG-10001',
            'password' => 'SecretPassword1',
            'role' => 'examiner',
            'directorate_id' => Directorate::factory()->create()->id,
        ]);

        $response->assertStatus(422)->assertJsonValidationErrors(['staff_id']);
    }

    public function test_member_cannot_change_their_own_staff_id(): void
    {
        $member = User::factory()->create([
            'role' => UserRole::Examiner,
            'staff_id' => 'ECG-20002',
        ]);

        $response = $this->actingAs($member)->putJson("/api/v1/users/{$member->id}", [
            'staff_id' => 'ECG-99999',
        ]);

        $response->assertStatus(422)->assertJsonValidationErrors(['staff_id']);

        $this->assertDatabaseHas('users', [
            'id' => $member->id,
            'staff_id' => 'ECG-20002',
        ]);
    }

    public function test_users_can_be_searched_by_staff_id(): void
    {
        $itAdmin = User::factory()->superadmin()->create();
        User::factory()->create(['name' => 'Kwame Boateng', 'staff_id' => 'ECG-55555']);
        User::factory()->create(['name' => 'Someone Else', 'staff_id' => 'ECG-11111']);

        $response = $this->actingAs($itAdmin)->getJson('/api/v1/users?search=55555');

        $response->assertOk()->assertJsonPath('data.0.name', 'Kwame Boateng');
        $this->assertCount(1, $response->json('data'));
    }
}
