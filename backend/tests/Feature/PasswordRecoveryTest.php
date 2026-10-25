<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Password recovery is admin-driven: an it-admin issues a temporary password
 * (on account creation or reset), and the user can change their password
 * only while on that temporary password - never at any other time.
 */
class PasswordRecoveryTest extends TestCase
{
    use RefreshDatabase;

    private function onTemporaryPassword(array $attributes = []): User
    {
        $user = User::factory()->create(array_merge(['password' => 'TempPassword1'], $attributes));
        $user->forceFill(['must_change_password' => true])->save();

        return $user->fresh();
    }

    public function test_new_users_must_change_their_temporary_password(): void
    {
        $itAdmin = User::factory()->superadmin()->create();

        $this->actingAs($itAdmin)->postJson('/api/v1/users', [
            'name' => 'New Starter',
            'email' => 'new.starter@ecg-exam.local',
            'password' => 'TempPassword1',
            'role' => 'examiner',
            'directorate_id' => \App\Models\Directorate::factory()->create()->id,
        ])->assertCreated()->assertJsonPath('data.must_change_password', true);
    }

    public function test_it_admin_can_reset_a_password(): void
    {
        $itAdmin = User::factory()->superadmin()->create();
        $user = User::factory()->create(['password' => 'forgotten-password']);
        $user->forceFill(['locked_at' => now(), 'failed_login_attempts' => 3])->save();
        $user->createToken('api');

        $this->actingAs($itAdmin)
            ->postJson("/api/v1/users/{$user->id}/reset-password", ['password' => 'TempPassword2'])
            ->assertOk()
            ->assertJsonPath('data.must_change_password', true)
            ->assertJsonPath('data.locked_at', null);

        $user->refresh();
        $this->assertTrue(Hash::check('TempPassword2', $user->password));
        $this->assertSame(0, $user->tokens()->count(), 'old sessions/tokens must be revoked');
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.password_reset', 'entity_id' => $user->id]);
    }

    public function test_only_it_admins_can_reset_passwords(): void
    {
        $target = User::factory()->create();

        foreach ([UserRole::Moderator, UserRole::Examiner] as $role) {
            $actor = User::factory()->create(['role' => $role]);

            $this->actingAs($actor)
                ->postJson("/api/v1/users/{$target->id}/reset-password", ['password' => 'TempPassword3'])
                ->assertStatus(403);
        }
    }

    public function test_user_on_temporary_password_is_blocked_from_everything_else(): void
    {
        $user = $this->onTemporaryPassword();

        $this->actingAs($user)->getJson('/api/v1/me')->assertOk();
        $this->actingAs($user)
            ->getJson('/api/v1/questions')
            ->assertStatus(403)
            ->assertJsonPath('code', 'password_change_required');
    }

    public function test_user_can_replace_their_temporary_password(): void
    {
        $user = $this->onTemporaryPassword();

        $this->actingAs($user)->postJson('/api/v1/me/password', [
            'current_password' => 'TempPassword1',
            'password' => 'MyOwnPassword9',
            'password_confirmation' => 'MyOwnPassword9',
        ])->assertOk()->assertJsonPath('data.must_change_password', false);

        $user->refresh();
        $this->assertTrue(Hash::check('MyOwnPassword9', $user->password));
        $this->actingAs($user)->getJson('/api/v1/questions')->assertOk();
    }

    public function test_changing_requires_the_correct_temporary_password(): void
    {
        $user = $this->onTemporaryPassword();

        $this->actingAs($user)->postJson('/api/v1/me/password', [
            'current_password' => 'not-the-temp-password',
            'password' => 'MyOwnPassword9',
            'password_confirmation' => 'MyOwnPassword9',
        ])->assertStatus(422)->assertJsonValidationErrors(['current_password']);

        $this->assertTrue($user->fresh()->must_change_password);
    }

    public function test_new_password_must_be_confirmed_and_different(): void
    {
        $user = $this->onTemporaryPassword();

        $this->actingAs($user)->postJson('/api/v1/me/password', [
            'current_password' => 'TempPassword1',
            'password' => 'TempPassword1',
            'password_confirmation' => 'something-else',
        ])->assertStatus(422)->assertJsonValidationErrors(['password']);
    }

    public function test_users_cannot_change_their_password_without_a_temporary_one(): void
    {
        $user = User::factory()->create(['password' => 'current-password']);

        $this->actingAs($user)->postJson('/api/v1/me/password', [
            'current_password' => 'current-password',
            'password' => 'AnotherPassword9',
            'password_confirmation' => 'AnotherPassword9',
        ])->assertStatus(403);

        $this->assertTrue(Hash::check('current-password', $user->fresh()->password));
    }

    public function test_password_cannot_be_changed_through_the_user_update_endpoint(): void
    {
        $user = User::factory()->create(['password' => 'current-password']);

        $this->actingAs($user)
            ->putJson("/api/v1/users/{$user->id}", ['password' => 'hijacked-password'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['password']);

        $this->assertTrue(Hash::check('current-password', $user->fresh()->password));
    }

    public function test_login_after_reset_reports_the_temporary_password(): void
    {
        $user = $this->onTemporaryPassword();

        $this->signInWithTwoFactor($user->email, 'TempPassword1')
            ->assertOk()
            ->assertJsonPath('data.user.must_change_password', true);
    }
}
