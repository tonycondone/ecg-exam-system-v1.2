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
 * Directorate -> Job role -> Subject -> Question: each level must sit inside
 * the one above it, for questions and for people's job roles.
 */
class QuestionStructureTest extends TestCase
{
    use RefreshDatabase;

    private Directorate $transmission;

    private JobRole $lineman;

    private Subject $safety;

    protected function setUp(): void
    {
        parent::setUp();

        $this->transmission = Directorate::factory()->create(['name' => 'Transmission']);
        $this->lineman = JobRole::factory()->create(['directorate_id' => $this->transmission->id, 'name' => 'Lineman']);
        $this->safety = Subject::factory()->create(['job_role_id' => $this->lineman->id, 'name' => 'Safety']);
    }

    private function author(): User
    {
        return User::factory()->create(['role' => UserRole::Examiner, 'directorate_id' => $this->transmission->id]);
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'directorate_id' => $this->transmission->id,
            'job_role_id' => $this->lineman->id,
            'subject_id' => $this->safety->id,
            'question_text' => 'What must you wear when working at height?',
            'question_type' => 'mcq',
            'options' => [['key' => 'A', 'text' => 'A harness'], ['key' => 'B', 'text' => 'Nothing']],
            'correct_answer' => 'A',
            'marks' => 1,
            'difficulty' => 'easy',
        ], $overrides);
    }

    public function test_a_question_is_filed_under_directorate_job_role_and_subject(): void
    {
        $this->actingAs($this->author())->postJson('/api/v1/questions', $this->payload())
            ->assertCreated()
            ->assertJsonPath('data.directorate_id', $this->transmission->id)
            ->assertJsonPath('data.job_role_id', $this->lineman->id)
            ->assertJsonPath('data.subject_id', $this->safety->id)
            ->assertJsonMissingPath('data.training_program_id')
            ->assertJsonMissingPath('data.topic_id');
    }

    public function test_job_role_must_belong_to_the_directorate(): void
    {
        $other = JobRole::factory()->create(['name' => 'Meter reader']); // another directorate

        $this->actingAs($this->author())
            ->postJson('/api/v1/questions', $this->payload([
                'job_role_id' => $other->id,
                'subject_id' => Subject::factory()->create(['job_role_id' => $other->id])->id,
            ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['job_role_id' => 'Choose a job role from the selected directorate.']);
    }

    public function test_subject_must_belong_to_the_job_role(): void
    {
        $engineer = JobRole::factory()->create(['directorate_id' => $this->transmission->id]);
        $foreignSubject = Subject::factory()->create(['job_role_id' => $engineer->id]);

        $this->actingAs($this->author())
            ->postJson('/api/v1/questions', $this->payload(['subject_id' => $foreignSubject->id]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['subject_id' => 'Choose a subject from the selected job role.']);
    }

    public function test_subjects_can_be_listed_for_one_job_role(): void
    {
        Subject::factory()->create(['name' => 'Elsewhere']); // another job role

        $rows = $this->actingAs($this->author())
            ->getJson("/api/v1/subjects?job_role_id={$this->lineman->id}")
            ->assertOk()
            ->json('data.data');

        $this->assertSame(['Safety'], array_column($rows, 'name'));
    }

    public function test_admins_and_superadmins_need_a_directorate_but_not_a_job_role(): void
    {
        $itAdmin = User::factory()->superadmin()->create();
        $base = ['password' => 'TempPassword1', 'role' => 'examiner'];

        // Admins write for any job role in their one directorate.
        $this->actingAs($itAdmin)->postJson('/api/v1/users', $base + [
            'name' => 'Kojo Author',
            'email' => 'kojo@ecg-exam.local',
            'directorate_id' => $this->transmission->id,
        ])->assertCreated()
            ->assertJsonPath('data.directorate_id', $this->transmission->id)
            ->assertJsonMissingPath('data.job_role_id');

        $this->actingAs($itAdmin)->postJson('/api/v1/users', $base + [
            'name' => 'No Directorate',
            'email' => 'nowhere@ecg-exam.local',
        ])->assertStatus(422)->assertJsonValidationErrors(['directorate_id' => 'Choose the directorate they work in.']);
    }

    public function test_candidate_is_no_longer_a_role(): void
    {
        $this->actingAs(User::factory()->superadmin()->create())->postJson('/api/v1/users', [
            'name' => 'Old Style',
            'email' => 'old@ecg-exam.local',
            'password' => 'TempPassword1',
            'role' => 'candidate',
            'directorate_id' => $this->transmission->id,
        ])->assertStatus(422)->assertJsonValidationErrors(['role']);
    }

    public function test_superadmins_have_no_directorate(): void
    {
        $itAdmin = User::factory()->superadmin()->create();
        $author = $this->author();

        $this->actingAs($itAdmin)
            ->putJson("/api/v1/users/{$author->id}", ['role' => 'superadmin'])
            ->assertOk()
            ->assertJsonPath('data.directorate_id', null);
    }

    public function test_nobody_changes_their_own_role(): void
    {
        $itAdmin = User::factory()->superadmin()->create();

        // The only Superadmin (IT) can't lock everyone out of account management.
        $this->actingAs($itAdmin)
            ->putJson("/api/v1/users/{$itAdmin->id}", ['role' => 'examiner', 'directorate_id' => $this->transmission->id])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['role' => 'You cannot change your own role. Ask another Superadmin (IT).']);

        // Sending their unchanged role (as the edit form does) is fine.
        $this->actingAs($itAdmin)
            ->putJson("/api/v1/users/{$itAdmin->id}", ['role' => 'superadmin', 'name' => 'Renamed'])
            ->assertOk()
            ->assertJsonPath('data.name', 'Renamed');
    }

    public function test_organisation_overview_lists_each_job_roles_subjects(): void
    {
        $itAdmin = User::factory()->superadmin()->create();

        $row = collect($this->actingAs($itAdmin)->getJson('/api/v1/admin/organisation')->json('data'))
            ->firstWhere('name', 'Transmission');

        $this->assertSame('Lineman', $row['job_roles'][0]['name']);
        $this->assertSame(['Safety'], array_column($row['job_roles'][0]['subjects'], 'name'));
    }
}
