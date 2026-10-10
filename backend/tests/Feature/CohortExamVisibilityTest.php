<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Cohort;
use App\Models\Exam;
use App\Models\ExamQuestion;
use App\Models\Question;
use App\Models\TrainingProgram;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Cohort-based candidate visibility for published exams (previously a
 * documented placeholder: GET /exams/mine returned every published exam).
 * Also covers the cohort CRUD + membership endpoints.
 */
class CohortExamVisibilityTest extends TestCase
{
    use RefreshDatabase;

    private User $author;

    private TrainingProgram $program;

    protected function setUp(): void
    {
        parent::setUp();

        $this->author = User::factory()->create(['role' => UserRole::Admin]);
        $this->program = TrainingProgram::factory()->create();
    }

    private function publishExam(array $attributes = []): Exam
    {
        $exam = Exam::create(array_merge([
            'training_program_id' => $this->program->id,
            'name' => 'Assignments exam ' . uniqid(),
            'duration_minutes' => 30,
            'pass_mark' => 50,
            'status' => 'published',
            'created_by' => $this->author->id,
        ], $attributes));

        // attempt-start and exam-show tests need a frozen question attached;
        // the visibility tests only need the row and tolerate an empty set.
        $question = Question::factory()->approved()->create();
        ExamQuestion::create([
            'exam_id' => $exam->id,
            'question_id' => $question->id,
            'question_version_id' => $question->current_version_id,
            'position' => 1,
            'marks' => 5,
        ]);

        $question = Question::factory()->approved()->create();
        ExamQuestion::create([
            'exam_id' => $exam->id,
            'question_id' => $question->id,
            'question_version_id' => $question->current_version_id,
            'position' => 1,
            'marks' => 5,
        ]);

        return $exam;
    }

    public function test_candidate_sees_unassigned_published_exams(): void
    {
        $exam = $this->publishExam();
        $candidate = User::factory()->create(['role' => UserRole::Candidate]);

        $this->actingAs($candidate)
            ->getJson('/api/v1/exams/mine')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $exam->id);
    }

    public function test_candidate_does_not_see_exams_of_a_cohort_they_are_not_in(): void
    {
        $cohort = Cohort::create(['training_program_id' => $this->program->id, 'name' => 'Alpha']);
        $this->publishExam(['cohort_id' => $cohort->id]);
        $this->publishExam(); // unassigned, must stay visible

        $candidate = User::factory()->create(['role' => UserRole::Candidate]);

        $response = $this->actingAs($candidate)->getJson('/api/v1/exams/mine');

        $response->assertOk()->assertJsonCount(1, 'data');
        $this->assertNull($response->json('data.0.cohort_id'));
    }

    public function test_candidate_sees_exams_assigned_to_their_cohort(): void
    {
        $cohort = Cohort::create(['training_program_id' => $this->program->id, 'name' => 'Beta']);
        $exam = $this->publishExam(['cohort_id' => $cohort->id]);
        $candidate = User::factory()->create(['role' => UserRole::Candidate]);

        $cohort->users()->attach($candidate->id);

        $this->actingAs($candidate)
            ->getJson('/api/v1/exams/mine')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $exam->id);
    }

    public function test_staff_see_all_published_exams_in_mine(): void
    {
        $cohort = Cohort::create(['training_program_id' => $this->program->id, 'name' => 'Gamma']);
        $this->publishExam(['cohort_id' => $cohort->id]);
        $this->publishExam();
        $this->publishExam();

        $this->actingAs($this->author)
            ->getJson('/api/v1/exams/mine')
            ->assertOk()
            ->assertJsonCount(3, 'data');
    }

    public function test_it_admin_and_admin_can_manage_cohorts_and_membership(): void
    {
        $itAdmin = User::factory()->itAdmin()->create();

        $created = $this->actingAs($itAdmin)->postJson('/api/v1/cohorts', [
            'training_program_id' => $this->program->id,
            'name' => 'Intake 2026',
        ]);

        $created->assertStatus(201)->assertJsonPath('data.name', 'Intake 2026');
        $cohortId = $created->json('data.id');

        $candidate = User::factory()->create(['role' => UserRole::Candidate]);

        $this->actingAs($itAdmin)
            ->postJson("/api/v1/cohorts/{$cohortId}/users", ['user_ids' => [$candidate->id]])
            ->assertOk()
            ->assertJsonCount(1, 'data.users');

        $this->assertDatabaseHas('cohort_user', [
            'cohort_id' => $cohortId,
            'user_id' => $candidate->id,
        ]);

        // Non-candidates must be refused when attaching.
        $staff = User::factory()->create(['role' => UserRole::Admin]);
        $this->actingAs($itAdmin)
            ->postJson("/api/v1/cohorts/{$cohortId}/users", ['user_ids' => [$staff->id]])
            ->assertStatus(422);

        $this->actingAs($itAdmin)
            ->deleteJson("/api/v1/cohorts/{$cohortId}/users", ['user_ids' => [$candidate->id]])
            ->assertOk();

        $this->assertDatabaseMissing('cohort_user', [
            'cohort_id' => $cohortId,
            'user_id' => $candidate->id,
        ]);
    }

    public function test_candidates_cannot_manage_cohorts(): void
    {
        $candidate = User::factory()->create(['role' => UserRole::Candidate]);

        $this->actingAs($candidate)
            ->getJson('/api/v1/cohorts')
            ->assertStatus(403);

        $this->actingAs($candidate)
            ->postJson('/api/v1/cohorts', [
                'training_program_id' => $this->program->id,
                'name' => 'Nope',
            ])
            ->assertStatus(403);
    }

    public function test_exam_store_accepts_a_cohort_id(): void
    {
        $cohort = Cohort::create(['training_program_id' => $this->program->id, 'name' => 'Delta']);

        $response = $this->actingAs($this->author)->postJson('/api/v1/exams', [
            'training_program_id' => $this->program->id,
            'cohort_id' => $cohort->id,
            'name' => 'Cohort exam',
            'duration_minutes' => 20,
            'pass_mark' => 60,
        ]);

        $response->assertStatus(201)->assertJsonPath('data.cohort_id', $cohort->id);
    }

    public function test_exam_store_rejects_an_unknown_cohort_id(): void
    {
        $this->actingAs($this->author)->postJson('/api/v1/exams', [
            'training_program_id' => $this->program->id,
            'cohort_id' => 999999,
            'name' => 'Bad cohort',
            'duration_minutes' => 20,
            'pass_mark' => 60,
        ])->assertStatus(422)->assertJsonValidationErrors(['cohort_id']);
    }

    /**
     * GET /exams/mine hides cohort-restricted exams, but without a matching
     * guard on attempt-start a candidate could bypass the filter by simply
     * POSTing /exams/{id}/attempts/start with the hidden exam's id.
     */
    public function test_candidate_cannot_start_an_attempt_on_an_exam_from_a_cohort_they_are_not_in(): void
    {
        $cohort = Cohort::create(['training_program_id' => $this->program->id, 'name' => 'Hidden']);
        $exam = $this->publishExam(['cohort_id' => $cohort->id]);
        $outsider = User::factory()->create(['role' => UserRole::Candidate]);

        $this->actingAs($outsider)
            ->postJson("/api/v1/exams/{$exam->id}/attempts/start")
            ->assertStatus(403)
            ->assertJson(['success' => false]);

        $this->assertDatabaseMissing('exam_attempts', [
            'exam_id' => $exam->id,
            'user_id' => $outsider->id,
        ]);
    }

    public function test_candidate_in_the_cohort_can_start_an_attempt(): void
    {
        $cohort = Cohort::create(['training_program_id' => $this->program->id, 'name' => 'Members']);
        $exam = $this->publishExam(['cohort_id' => $cohort->id]);
        $member = User::factory()->create(['role' => UserRole::Candidate]);
        $cohort->users()->attach($member->id);

        $this->actingAs($member)
            ->postJson("/api/v1/exams/{$exam->id}/attempts/start")
            ->assertStatus(201)
            ->assertJsonPath('data.exam_id', $exam->id);
    }

    public function test_candidate_cannot_read_exam_details_of_a_cohort_exam_via_the_detail_endpoint(): void
    {
        $cohort = Cohort::create(['training_program_id' => $this->program->id, 'name' => 'Secret']);
        $exam = $this->publishExam(['cohort_id' => $cohort->id]);
        $outsider = User::factory()->create(['role' => UserRole::Candidate]);

        $response = $this->actingAs($outsider)->getJson("/api/v1/exams/{$exam->id}");

        $response->assertStatus(403);
        $this->assertStringNotContainsString('question_id', $response->getContent());
    }

    public function test_staff_can_still_read_exam_details_via_the_detail_endpoint(): void
    {
        $cohort = Cohort::create(['training_program_id' => $this->program->id, 'name' => 'Visible']);
        $exam = $this->publishExam(['cohort_id' => $cohort->id]);

        $this->actingAs($this->author)
            ->getJson("/api/v1/exams/{$exam->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $exam->id);
    }
}
