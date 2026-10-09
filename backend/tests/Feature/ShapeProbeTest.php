<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ShapeProbeTest extends TestCase
{
    use RefreshDatabase;

    public function test_probe_shapes(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Superadmin, 'directorate_id' => null]);
        User::factory()->count(2)->create(['role' => UserRole::Candidate]);

        $questions = $this->actingAs($admin)->getJson('/api/v1/questions?per_page=2');
        fwrite(STDERR, "\n=== /questions ===\n" . json_encode($questions->json(), JSON_PRETTY_PRINT) . "\n");

        $users = $this->actingAs($admin)->getJson('/api/v1/users?per_page=2');
        fwrite(STDERR, "\n=== /users ===\n" . json_encode($users->json(), JSON_PRETTY_PRINT) . "\n");

        $this->assertTrue(true);
    }
}
