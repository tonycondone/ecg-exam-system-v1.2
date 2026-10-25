<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Directorate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Lists page their rows at the size the screen asks for, but never more
 * than the server allows: 100 rows, or 500 for the short reference lists
 * that fill dropdowns.
 */
class PaginationTest extends TestCase
{
    use RefreshDatabase;

    public function test_lists_use_the_requested_page_size(): void
    {
        $itAdmin = User::factory()->superadmin()->create();
        User::factory()->count(12)->create();

        $this->actingAs($itAdmin)->getJson('/api/v1/users?per_page=7')
            ->assertOk()
            ->assertJsonCount(7, 'data')
            ->assertJsonPath('meta.per_page', 7)
            ->assertJsonPath('meta.last_page', 2);

        $this->actingAs($itAdmin)->getJson('/api/v1/admin/sign-ins?per_page=9')->assertOk()->assertJsonPath('meta.per_page', 9);
        $this->actingAs($itAdmin)->getJson('/api/v1/admin/activity?per_page=9')->assertOk()->assertJsonPath('meta.per_page', 9);
    }

    public function test_page_size_is_capped(): void
    {
        $itAdmin = User::factory()->superadmin()->create();
        $admin = User::factory()->create(['role' => UserRole::Examiner]);

        $this->actingAs($itAdmin)->getJson('/api/v1/users?per_page=100000')->assertJsonPath('meta.per_page', 100);
        $this->actingAs($itAdmin)->getJson('/api/v1/users?per_page=0')->assertJsonPath('meta.per_page', 1);
        $this->actingAs($admin)->getJson('/api/v1/questions?per_page=5000')->assertJsonPath('meta.per_page', 100);

        // Dropdown sources may return up to 500 in one go.
        Directorate::factory()->count(3)->create();
        $this->actingAs($admin)->getJson('/api/v1/directorates?per_page=500')->assertJsonPath('data.per_page', 500);
        $this->actingAs($admin)->getJson('/api/v1/directorates?per_page=9999')->assertJsonPath('data.per_page', 500);
    }
}
