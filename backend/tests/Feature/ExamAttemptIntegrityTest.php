<?php

namespace Tests\Feature;

use App\Enums\AttemptStatus;
use App\Enums\UserRole;
use App\Models\Exam;
use App\Models\ExamQuestion;
use App\Models\Question;
use App\Models\TrainingProgram;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Regression tests for the exam-integrity findings (H2):
 *  - submitAnswer()/show() echoed is_correct + marks_awarded while the
 *    attempt was still open, letting a candidate probe every option and read
 *    back which one was right, and
 *  - the exam deadline was only enforced by the browser countdown, so answers
 *    kept being accepted after time was up.
 */
class ExamAttemptIntegrityTest extends TestCase
{
    use RefreshDatabase;

    private Exam $exam;

    private Question $question;

    private User $candidate;

    protected function setUp(): void
    {
        parent::setUp();

        $author = User::factory()->create(['role' => UserRole::Superadmin]);

        $this->question = Question::factory()->approved()->create();

        $this->exam = Exam::create([
            'training_program_id' => TrainingProgram::factory()->create()->id,
            'name' => 'Timed exam',
            'duration_minutes' => 10,
            'pass_mark' => 50,
            'status' => 'published',
            'created_by' => $author->id,
        ]);

        ExamQuestion::create([
            'exam_id' => $this->exam->id,
            'question_id' => $this->question->id,
            'question_version_id' => $this->question->current_version_id,
            'position' => 1,
            'marks' => 2,
        ]);

        $this->candidate = User::factory()->create(['role' => UserRole::Candidate]);
    }

    private function startAttempt(): int
    {
        $response = $this->actingAs($this->candidate)
            ->postJson("/api/v1/exams/{$this->exam->id}/attempts/start");

        $response->assertStatus(201);

        return (int) $response->json('data.id');
    }

    public function test_grading_feedback_is_hidden_while_the_attempt_is_in_progress(): void
    {
        $attemptId = $this->startAttempt();

        $save = $this->actingAs($this->candidate)->postJson("/api/v1/attempts/{$attemptId}/answers", [
            'question_id' => $this->question->id,
            'answer' => 'A', // the correct answer
        ]);

        $save->assertOk();
        $this->assertNull($save->json('data.is_correct'));
        $this->assertNull($save->json('data.marks_awarded'));

        // Grading must still happen server-side...
        $stored = DB::table('attempt_answers')
            ->where('attempt_id', $attemptId)
            ->where('question_id', $this->question->id)
            ->first();
        $this->assertNotNull($stored);
        $this->assertEquals(1, (int) $stored->is_correct);

        // ...and reading the attempt back must not leak it either.
        $fetch = $this->actingAs($this->candidate)->getJson("/api/v1/attempts/{$attemptId}");

        $fetch->assertOk()
            ->assertJsonPath('data.status', AttemptStatus::InProgress->value);

        $this->assertNull($fetch->json('data.answers.0.is_correct'));
        $this->assertNull($fetch->json('data.answers.0.marks_awarded'));
    }

    public function test_grading_feedback_is_visible_once_the_attempt_is_submitted(): void
    {
        $attemptId = $this->startAttempt();

        $this->actingAs($this->candidate)->postJson("/api/v1/attempts/{$attemptId}/answers", [
            'question_id' => $this->question->id,
            'answer' => 'A',
        ])->assertOk();

        $this->actingAs($this->candidate)
            ->postJson("/api/v1/attempts/{$attemptId}/submit")
            ->assertOk();

        $result = $this->actingAs($this->candidate)->getJson("/api/v1/attempts/{$attemptId}/result");

        $result->assertOk();
        $this->assertTrue((bool) $result->json('data.answers.0.is_correct'));
        $this->assertNotNull($result->json('data.answers.0.marks_awarded'));
    }

    public function test_answers_are_rejected_after_the_deadline_but_the_attempt_can_be_finalised(): void
    {
        $attemptId = $this->startAttempt();

        // Wind the clock back past started_at + duration_minutes (10 minutes).
        DB::table('exam_attempts')
            ->where('id', $attemptId)
            ->update(['started_at' => now()->subMinutes(30)->toDateTimeString()]);

        $late = $this->actingAs($this->candidate)->postJson("/api/v1/attempts/{$attemptId}/answers", [
            'question_id' => $this->question->id,
            'answer' => 'B',
        ]);

        $late->assertStatus(422)
            ->assertJson(['success' => false])
            ->assertJsonPath('message', 'The time for this attempt has expired - answers are no longer accepted.');

        $this->assertDatabaseMissing('attempt_answers', [
            'attempt_id' => $attemptId,
            'question_id' => $this->question->id,
        ]);

        // Finalising is still allowed so the attempt does not strand forever.
        $this->actingAs($this->candidate)
            ->postJson("/api/v1/attempts/{$attemptId}/submit")
            ->assertOk()
            ->assertJsonPath('data.status', AttemptStatus::Submitted->value);

        $this->assertDatabaseHas('exam_attempts', [
            'id' => $attemptId,
            'status' => AttemptStatus::Submitted->value,
        ]);
    }

    public function test_candidates_cannot_touch_another_candidates_attempt(): void
    {
        $attemptId = $this->startAttempt();

        $intruder = User::factory()->create(['role' => UserRole::Candidate]);

        $this->actingAs($intruder)
            ->getJson("/api/v1/attempts/{$attemptId}")
            ->assertStatus(403);

        $this->actingAs($intruder)
            ->postJson("/api/v1/attempts/{$attemptId}/answers", [
                'question_id' => $this->question->id,
                'answer' => 'A',
            ])
            ->assertStatus(403);

        $this->actingAs($intruder)
            ->postJson("/api/v1/attempts/{$attemptId}/submit")
            ->assertStatus(403);
    }
}
