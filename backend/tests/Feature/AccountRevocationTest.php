<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Deactivating, locking or deleting an account must cut off access that was
 * granted before the change (sessions and bearer tokens), and bearer tokens
 * must expire instead of living forever.
 */
class AccountRevocationTest extends TestCase
{
    use RefreshDatabase;

    private function bearerGet(string $token, string $uri)
    {
        // Drop any user cached on the guards by earlier requests so each call
        // authenticates from the token alone.
        $this->app['auth']->forgetGuards();

        return $this->withToken($token)->getJson($uri);
    }

    public function test_session_user_is_rejected_once_deactivated(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->getJson('/api/v1/me')->assertOk();

        $user->update(['status' => 'inactive']);

        $this->actingAs($user->fresh())
            ->getJson('/api/v1/me')
            ->assertStatus(401)
            ->assertJson(['success' => false, 'message' => 'Account is inactive.']);
    }

    public function test_session_user_is_rejected_once_locked(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['locked_at' => now(), 'failed_login_attempts' => 3])->save();

        $this->actingAs($user->fresh())->getJson('/api/v1/me')->assertStatus(401);
    }

    public function test_deactivation_by_it_admin_revokes_existing_tokens(): void
    {
        $itAdmin = User::factory()->superadmin()->create();
        $user = User::factory()->create();
        $token = $user->createToken('api')->plainTextToken;

        $this->bearerGet($token, '/api/v1/me')->assertOk();

        $this->app['auth']->forgetGuards();
        $this->actingAs($itAdmin)
            ->putJson("/api/v1/users/{$user->id}", ['status' => 'inactive'])
            ->assertOk();

        $this->assertSame(0, $user->tokens()->count());
        $this->bearerGet($token, '/api/v1/me')->assertStatus(401);
    }

    public function test_lockout_revokes_existing_tokens(): void
    {
        $user = User::factory()->create(['password' => 'correct-password']);
        $token = $user->createToken('api')->plainTextToken;

        foreach (range(1, 3) as $i) {
            $this->postJson('/api/v1/login', [
                'email' => $user->email,
                'password' => "wrong-{$i}",
            ]);
        }

        $this->assertTrue($user->fresh()->isLocked());
        $this->assertSame(0, $user->tokens()->count());
        $this->bearerGet($token, '/api/v1/me')->assertStatus(401);
    }

    public function test_deleting_a_user_revokes_existing_tokens(): void
    {
        $user = User::factory()->create();
        $user->createToken('api');

        $user->delete();

        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_deactivation_removes_stored_sessions(): void
    {
        config(['session.driver' => 'database']);
        $user = User::factory()->create();

        DB::table('sessions')->insert([
            'id' => 'test-session-id',
            'user_id' => $user->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'phpunit',
            'payload' => '',
            'last_activity' => now()->timestamp,
        ]);

        $user->update(['status' => 'inactive']);

        $this->assertDatabaseMissing('sessions', ['user_id' => $user->id]);
    }

    public function test_bearer_tokens_expire(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('api')->plainTextToken;

        $this->bearerGet($token, '/api/v1/me')->assertOk();

        $this->travel(config('sanctum.expiration') + 1)->minutes();

        $this->bearerGet($token, '/api/v1/me')->assertStatus(401);
    }

    public function test_unrelated_profile_edits_do_not_revoke_access(): void
    {
        $user = User::factory()->create();
        $user->createToken('api');

        // Unrelated profile edits must not log the user out.
        $user->update(['name' => 'Renamed']);

        $this->assertSame(1, $user->tokens()->count());
    }
}
