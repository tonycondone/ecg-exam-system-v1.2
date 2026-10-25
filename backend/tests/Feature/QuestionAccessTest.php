<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Directorate;
use App\Models\JobRole;
use App\Models\Question;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Who sees and does what with questions:
 *  - IT admins never see questions.
 *  - Admins write for their one directorate and only see their own questions.
 *  - Superadmins see and review every submitted question in their
 *    directorate, and can write questions too.
 *  - A draft is only ever seen by its author.
 */
class QuestionAccessTest extends TestCase
{
    use RefreshDatabase;

    private Directorate $transmission;

    private JobRole $lineman;

    private Subject $safety;

    protected function setUp(): void
    {
        parent::setUp();

        $this->transmission = Directorate::factory()->create();
        $this->lineman = JobRole::factory()->create(['directorate_id' => $this->transmission->id]);
        $this->safety = Subject::factory()->create(['job_role_id' => $this->lineman->id]);
    }

    private function user(UserRole $role, ?Directorate $directorate = null): User
    {
        return User::factory()->create([
            'role' => $role,
            'directorate_id' => $role === UserRole::Superadmin ? null : ($directorate ?? $this->transmission)->id,
        ]);
    }

    private function questionBy(User $author, array $attributes = []): Question
    {
        return Question::factory()->create(array_merge([
            'directorate_id' => $this->transmission->id,
            'job_role_id' => $this->lineman->id,
            'subject_id' => $this->safety->id,
            'created_by' => $author->id,
        ], $attributes));
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'directorate_id' => $this->transmission->id,
            'job_role_id' => $this->lineman->id,
            'subject_id' => $this->safety->id,
            'question_text' => 'Which PPE is required at height?',
            'question_type' => 'mcq',
            'options' => [['key' => 'A', 'text' => 'Harness'], ['key' => 'B', 'text' => 'None']],
            'correct_answer' => 'A',
            'marks' => 1,
            'difficulty' => 'easy',
        ], $overrides);
    }

    public function test_it_admins_cannot_see_or_write_questions(): void
    {
        $itAdmin = $this->user(UserRole::Superadmin);
        $question = $this->questionBy($this->user(UserRole::Examiner));

        $this->actingAs($itAdmin)->getJson('/api/v1/questions')->assertStatus(403);
        $this->actingAs($itAdmin)->getJson("/api/v1/questions/{$question->id}")->assertStatus(403);
        $this->actingAs($itAdmin)->getJson('/api/v1/questions/pipeline')->assertStatus(403);
        $this->actingAs($itAdmin)->postJson('/api/v1/questions', $this->payload())->assertStatus(403);
    }

    public function test_admins_only_see_the_questions_they_wrote(): void
    {
        $ama = $this->user(UserRole::Examiner);
        $kofi = $this->user(UserRole::Examiner);
        $mine = $this->questionBy($ama);
        $theirs = $this->questionBy($kofi);

        $listed = $this->actingAs($ama)->getJson('/api/v1/questions')->assertOk()->json('data');
        $this->assertSame([$mine->id], array_column($listed, 'id'));

        $this->actingAs($ama)->getJson("/api/v1/questions/{$theirs->id}")->assertStatus(403);
        $this->actingAs($ama)->putJson("/api/v1/questions/{$theirs->id}", [
            'question_text' => 'Hijacked', 'question_type' => 'true_false', 'correct_answer' => 'true', 'difficulty' => 'easy',
        ])->assertStatus(403);

        $pipeline = $this->actingAs($ama)->getJson('/api/v1/questions/pipeline')->assertOk()->json('data');
        $this->assertSame(1, $pipeline['total']);
    }

    public function test_superadmins_see_every_question_in_their_directorate_only(): void
    {
        $superadmin = $this->user(UserRole::Moderator);
        $inside = $this->questionBy($this->user(UserRole::Examiner), ['status' => 'pending', 'submitted_at' => now()]);

        $distribution = Directorate::factory()->create();
        $outside = $this->questionBy($this->user(UserRole::Examiner, $distribution), [
            'directorate_id' => $distribution->id,
            'job_role_id' => $role = JobRole::factory()->create(['directorate_id' => $distribution->id])->id,
            'subject_id' => Subject::factory()->create(['job_role_id' => $role])->id,
        ]);

        $listed = $this->actingAs($superadmin)->getJson('/api/v1/questions')->assertOk()->json('data');
        $this->assertSame([$inside->id], array_column($listed, 'id'));

        $this->actingAs($superadmin)->getJson("/api/v1/questions/{$inside->id}")
            ->assertOk()
            ->assertJsonPath('data.current_version.correct_answer', 'A');
        $this->actingAs($superadmin)->getJson("/api/v1/questions/{$outside->id}")->assertStatus(403);
    }

    public function test_drafts_are_private_to_their_author_even_from_superadmins(): void
    {
        $superadmin = $this->user(UserRole::Moderator);
        $otherSuperadmin = $this->user(UserRole::Moderator);
        $adminsDraft = $this->questionBy($this->user(UserRole::Examiner));
        $myDraft = $this->questionBy($superadmin);
        $colleaguesDraft = $this->questionBy($otherSuperadmin);

        // Lists and dashboard counts show only the superadmin's own draft.
        $listed = $this->actingAs($superadmin)->getJson('/api/v1/questions?status=draft')->assertOk()->json('data');
        $this->assertSame([$myDraft->id], array_column($listed, 'id'));
        $this->actingAs($superadmin)->getJson('/api/v1/questions/pipeline')
            ->assertOk()
            ->assertJsonPath('data.counts.draft', 1);

        // Someone else's draft can't be opened or edited.
        foreach ([$adminsDraft, $colleaguesDraft] as $draft) {
            $this->actingAs($superadmin)->getJson("/api/v1/questions/{$draft->id}")->assertStatus(403);
            $this->actingAs($superadmin)->putJson("/api/v1/questions/{$draft->id}", [
                'question_text' => 'Edited by someone else', 'question_type' => 'true_false', 'correct_answer' => 'true', 'difficulty' => 'easy',
            ])->assertStatus(403);
        }
        $this->actingAs($superadmin)->getJson("/api/v1/questions/{$myDraft->id}")->assertOk();

        // Once submitted, the superadmin sees it to review.
        $adminsDraft->update(['status' => 'pending', 'submitted_at' => now()]);
        $this->actingAs($superadmin)->getJson("/api/v1/questions/{$adminsDraft->id}")->assertOk();
    }

    public function test_a_superadmins_edit_of_an_approved_question_goes_to_pending_not_the_authors_drafts(): void
    {
        $superadmin = $this->user(UserRole::Moderator);
        $admin = $this->user(UserRole::Examiner);
        $edit = ['question_text' => 'Which PPE is required when working at height?', 'question_type' => 'true_false', 'correct_answer' => 'true', 'difficulty' => 'easy'];

        $approved = $this->questionBy($admin, ['status' => 'approved', 'approved_at' => now()]);
        $this->actingAs($superadmin)->putJson("/api/v1/questions/{$approved->id}", $edit)
            ->assertOk()
            ->assertJsonPath('data.status', 'pending');
        $this->actingAs($superadmin)->getJson("/api/v1/questions/{$approved->id}")->assertOk();

        // The author editing their own approved question gets it back as a draft.
        $mine = $this->questionBy($admin, ['status' => 'approved', 'approved_at' => now()]);
        $this->actingAs($admin)->putJson("/api/v1/questions/{$mine->id}", [...$edit, 'question_text' => 'Another wording'])
            ->assertOk()
            ->assertJsonPath('data.status', 'draft');
    }

    public function test_questions_are_written_for_the_authors_own_directorate(): void
    {
        $admin = $this->user(UserRole::Examiner);
        $other = Directorate::factory()->create();
        $otherRole = JobRole::factory()->create(['directorate_id' => $other->id]);

        $this->actingAs($admin)->postJson('/api/v1/questions', $this->payload([
            'directorate_id' => $other->id,
            'job_role_id' => $otherRole->id,
            'subject_id' => Subject::factory()->create(['job_role_id' => $otherRole->id])->id,
        ]))->assertStatus(422)->assertJsonValidationErrors([
            'directorate_id' => 'You can only write questions for your own directorate.',
        ]);
    }

    public function test_superadmins_can_write_questions_too(): void
    {
        $this->actingAs($this->user(UserRole::Moderator))
            ->postJson('/api/v1/questions', $this->payload())
            ->assertCreated();
    }

    public function test_only_superadmins_review_and_archive(): void
    {
        $admin = $this->user(UserRole::Examiner);
        $approved = $this->questionBy($admin, ['status' => 'approved', 'approved_at' => now()]);

        $this->actingAs($admin)->getJson('/api/v1/questions/approval-queue')->assertStatus(403);
        $this->actingAs($admin)->postJson("/api/v1/questions/{$approved->id}/archive")->assertStatus(403);

        $superadmin = $this->user(UserRole::Moderator);
        $this->actingAs($superadmin)->getJson('/api/v1/questions/approval-queue')->assertOk();
        $this->actingAs($superadmin)->postJson("/api/v1/questions/{$approved->id}/archive")
            ->assertOk()
            ->assertJsonPath('data.status', 'archived');
    }

    public function test_authors_can_delete_their_own_questions(): void
    {
        $admin = $this->user(UserRole::Examiner);
        $question = $this->questionBy($admin);

        $this->actingAs($this->user(UserRole::Examiner))
            ->deleteJson("/api/v1/questions/{$question->id}")
            ->assertStatus(403);

        $this->actingAs($admin)->deleteJson("/api/v1/questions/{$question->id}")->assertOk();
        $this->assertDatabaseMissing('questions', ['id' => $question->id]);
    }
}
