<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Directorate;
use App\Models\JobRole;
use App\Models\Question;
use App\Models\Subject;
use App\Models\User;
use App\Services\OrganisationCache;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The organisation tree is cached, and every change to what it shows clears
 * the cache and rebuilds it with the new data - so readers never see stale
 * directorates, job roles, subjects, counts or superadmins.
 */
class OrganisationCacheTest extends TestCase
{
    use RefreshDatabase;

    private User $itAdmin;

    private Directorate $grid;

    protected function setUp(): void
    {
        parent::setUp();

        $this->itAdmin = User::factory()->superadmin()->create();
        $this->grid = Directorate::factory()->create(['name' => 'Grid Operations']);
    }

    private function tree(): array
    {
        return $this->actingAs($this->itAdmin)->getJson('/api/v1/admin/organisation')->assertOk()->json('data');
    }

    private function cachedGrid(): array
    {
        return collect(Cache::get(OrganisationCache::KEY))->firstWhere('name', 'Grid Operations');
    }

    public function test_the_tree_is_served_from_the_cache_once_built(): void
    {
        $this->tree();
        $this->assertTrue(Cache::has(OrganisationCache::KEY));

        // A second read runs no database queries for the tree itself.
        DB::enableQueryLog();
        app(OrganisationCache::class)->get();
        $this->assertSame([], DB::getQueryLog());
    }

    public function test_adding_renaming_and_deleting_a_job_role_rebuilds_the_cache(): void
    {
        $this->tree();

        $this->actingAs($this->itAdmin)
            ->postJson("/api/v1/directorates/{$this->grid->id}/roles", ['name' => 'Lineman'])
            ->assertCreated();
        $this->assertSame(['Lineman'], array_column($this->cachedGrid()['job_roles'], 'name'));

        $role = JobRole::where('name', 'Lineman')->first();
        $this->actingAs($this->itAdmin)
            ->putJson("/api/v1/directorates/{$this->grid->id}/roles/{$role->id}", ['name' => 'Senior lineman'])
            ->assertOk();
        $this->assertSame(['Senior lineman'], array_column($this->cachedGrid()['job_roles'], 'name'));

        $this->actingAs($this->itAdmin)
            ->deleteJson("/api/v1/directorates/{$this->grid->id}/roles/{$role->id}")
            ->assertOk();
        $this->assertSame([], $this->cachedGrid()['job_roles']);
    }

    public function test_directorate_and_subject_changes_rebuild_the_cache(): void
    {
        $role = JobRole::factory()->create(['directorate_id' => $this->grid->id]);
        $this->tree();

        $this->actingAs($this->itAdmin)
            ->putJson("/api/v1/directorates/{$this->grid->id}", ['name' => 'Grid Operations', 'description' => 'Runs the grid'])
            ->assertOk();
        $this->assertSame('Runs the grid', $this->cachedGrid()['description']);

        $this->actingAs($this->itAdmin)
            ->postJson('/api/v1/subjects', ['job_role_id' => $role->id, 'name' => 'Safety'])
            ->assertCreated();
        $this->assertSame(['Safety'], array_column($this->cachedGrid()['job_roles'][0]['subjects'], 'name'));
    }

    public function test_new_questions_update_the_cached_counts(): void
    {
        $role = JobRole::factory()->create(['directorate_id' => $this->grid->id]);
        $subject = Subject::factory()->create(['job_role_id' => $role->id]);
        $this->tree();

        Question::factory()->count(2)->create([
            'directorate_id' => $this->grid->id,
            'job_role_id' => $role->id,
            'subject_id' => $subject->id,
        ]);

        $cachedRole = $this->cachedGrid()['job_roles'][0];
        $this->assertSame(2, $cachedRole['questions_count']);
        $this->assertSame(2, $cachedRole['subjects'][0]['questions_count']);
    }

    public function test_people_changes_update_the_cached_moderators_and_counts(): void
    {
        $this->tree();

        $kofi = User::factory()->create(['role' => UserRole::Examiner, 'directorate_id' => $this->grid->id, 'name' => 'Kofi']);
        $this->assertSame(1, $this->cachedGrid()['users_count']);
        $this->assertSame([], $this->cachedGrid()['moderators']);

        $this->actingAs($this->itAdmin)->putJson("/api/v1/users/{$kofi->id}", ['role' => 'moderator'])->assertOk();
        $this->assertSame(['Kofi'], array_column($this->cachedGrid()['moderators'], 'name'));
    }

    public function test_unrelated_changes_leave_the_cache_alone(): void
    {
        $person = User::factory()->create(['directorate_id' => $this->grid->id]);
        $this->tree();
        Cache::put(OrganisationCache::KEY, ['marker'], 3600);

        // A sign-in counter or a question's wording doesn't change the tree.
        $person->forceFill(['failed_login_attempts' => 2])->save();

        $this->assertSame(['marker'], Cache::get(OrganisationCache::KEY));
    }
}
