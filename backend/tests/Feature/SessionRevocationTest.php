<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureSessionIsCurrent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Resetting a password or authenticator signs the user out everywhere, and
 * replacing a temporary password signs out every other device - whatever
 * the session store is. (Tests use the array session driver, not the
 * database one, which is exactly the point: nothing here depends on a
 * `sessions` table, so it holds for Redis in production too.).
 */
class SessionRevocationTest extends TestCase
{
    use RefreshDatabase;

    /** Requests from the SPA's own origin get a cookie session, like the real web app. */
    private const SPA = ['Referer' => 'http://localhost'];

    private function signedInElsewhere(User $user, int $version)
    {
        // Another browser/device that signed in when the user's number was $version.
        // Fresh from the database, as the app loads the user on every request.
        return $this->withHeaders(self::SPA)->actingAs($user->fresh())->withSession([EnsureSessionIsCurrent::KEY => $version]);
    }

    public function test_signing_in_stamps_the_session_with_the_current_version(): void
    {
        $user = User::factory()->create(['password' => 'CorrectPassword1']);

        $this->signInWithTwoFactor($user->email, 'CorrectPassword1', self::SPA)->assertOk();

        $this->assertSame(0, session(EnsureSessionIsCurrent::KEY));
    }

    public function test_an_it_admin_password_reset_signs_the_user_out_everywhere(): void
    {
        $user = User::factory()->create();
        $itAdmin = User::factory()->superadmin()->create();

        $this->actingAs($itAdmin)
            ->postJson("/api/v1/users/{$user->id}/reset-password", ['password' => 'TempPassword123'])
            ->assertOk();
        $this->assertSame(1, $user->fresh()->session_version);

        $this->app['auth']->forgetGuards();
        $this->signedInElsewhere($user, 0)
            ->getJson('/api/v1/me')
            ->assertStatus(401)
            ->assertJsonPath('message', 'You were signed out because your password or authenticator was reset. Sign in again.');
    }

    public function test_an_authenticator_reset_signs_the_user_out_everywhere(): void
    {
        $user = User::factory()->create();
        $itAdmin = User::factory()->superadmin()->create();

        $this->actingAs($itAdmin)->postJson("/api/v1/users/{$user->id}/reset-two-factor")->assertOk();

        $this->app['auth']->forgetGuards();
        $this->signedInElsewhere($user, 0)->getJson('/api/v1/me')->assertStatus(401);
    }

    public function test_replacing_a_temporary_password_keeps_this_device_and_signs_out_the_others(): void
    {
        $user = User::factory()->create(['password' => 'TempPassword1']);
        $user->forceFill(['must_change_password' => true])->save();

        $this->signedInElsewhere($user, 0)->postJson('/api/v1/me/password', [
            'current_password' => 'TempPassword1',
            'password' => 'MyOwnPassword9',
            'password_confirmation' => 'MyOwnPassword9',
        ])->assertOk();

        // This device was re-stamped and carries on.
        $this->assertSame(1, session(EnsureSessionIsCurrent::KEY));
        $this->getJson('/api/v1/me')->assertOk();

        // A device still holding the old number is signed out.
        $this->app['auth']->forgetGuards();
        $this->signedInElsewhere($user->fresh(), 0)->getJson('/api/v1/me')->assertStatus(401);
    }

    public function test_ordinary_edits_do_not_sign_anyone_out(): void
    {
        $user = User::factory()->create();
        $itAdmin = User::factory()->superadmin()->create();

        $this->actingAs($itAdmin)->putJson("/api/v1/users/{$user->id}", ['name' => 'New Name'])->assertOk();
        $this->assertSame(0, $user->fresh()->session_version);

        $this->app['auth']->forgetGuards();
        $this->signedInElsewhere($user, 0)->getJson('/api/v1/me')->assertOk();
    }

    public function test_sessions_from_before_this_change_are_adopted_not_rejected(): void
    {
        $user = User::factory()->create();

        // No version in the session at all: it was started before the check existed.
        $this->withHeaders(self::SPA)->actingAs($user)->getJson('/api/v1/me')->assertOk();
        $this->assertSame(0, session(EnsureSessionIsCurrent::KEY));
    }
}
