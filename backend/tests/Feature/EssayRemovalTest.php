<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Directorate;
use App\Models\GeneratedSet;
use App\Models\GeneratedSetQuestion;
use App\Models\JobRole;
use App\Models\Question;
use App\Models\QuestionVersion;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Questions are multiple choice or true/false only: essays can't be created,
 * and migration 000032 deletes the ones that existed, repairing any question
 * set that used them.
 */
class EssayRemovalTest extends TestCase
{
    use RefreshDatabase;

    private Directorate $directorate;

    private JobRole $jobRole;

    private Subject $subject;

    private User $superadmin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->directorate = Directorate::factory()->create();
        $this->jobRole = JobRole::factory()->create(['directorate_id' => $this->directorate->id]);
        $this->subject = Subject::factory()->create(['job_role_id' => $this->jobRole->id]);
        $this->superadmin = User::factory()->create(['role' => UserRole::Superadmin, 'directorate_id' => $this->directorate->id]);
    }

    private function question(string $type): Question
    {
        $question = Question::factory()->approved()->create([
            'directorate_id' => $this->directorate->id,
            'job_role_id' => $this->jobRole->id,
            'subject_id' => $this->subject->id,
        ]);
        QuestionVersion::where('question_id', $question->id)->update(['question_type' => $type]);

        return $question->fresh();
    }

    public function test_essay_questions_cannot_be_created_or_edited_into(): void
    {
        $payload = [
            'directorate_id' => $this->directorate->id,
            'job_role_id' => $this->jobRole->id,
            'subject_id' => $this->subject->id,
            'question_text' => 'Explain earthing.',
            'question_type' => 'essay',
            'correct_answer' => 'Because...',
            'difficulty' => 'easy',
        ];

        $this->actingAs($this->superadmin)->postJson('/api/v1/questions', $payload)
            ->assertStatus(422)->assertJsonValidationErrors(['question_type']);

        $existing = $this->question('mcq');
        $this->actingAs($this->superadmin)->putJson("/api/v1/questions/{$existing->id}", $payload)
            ->assertStatus(422)->assertJsonValidationErrors(['question_type']);
    }

    public function test_the_migration_deletes_essays_and_repairs_the_sets_that_used_them(): void
    {
        $mcq = $this->question('mcq');
        $essay = $this->question('essay');
        $trueFalse = $this->question('true_false');
        $onlyEssay = $this->question('essay');

        // A set of mcq, essay, true/false - and a set that only held an essay.
        $mixed = GeneratedSet::create([
            'directorate_id' => $this->directorate->id, 'job_role_id' => $this->jobRole->id,
            'generated_by' => $this->superadmin->id, 'question_count' => 3, 'generated_at' => now(),
        ]);
        foreach ([$mcq, $essay, $trueFalse] as $i => $q) {
            GeneratedSetQuestion::create([
                'generated_set_id' => $mixed->id, 'question_id' => $q->id,
                'question_version_id' => $q->current_version_id, 'position' => $i + 1,
            ]);
        }
        $emptied = GeneratedSet::create([
            'directorate_id' => $this->directorate->id, 'job_role_id' => $this->jobRole->id,
            'generated_by' => $this->superadmin->id, 'question_count' => 1, 'generated_at' => now(),
        ]);
        GeneratedSetQuestion::create([
            'generated_set_id' => $emptied->id, 'question_id' => $onlyEssay->id,
            'question_version_id' => $onlyEssay->current_version_id, 'position' => 1,
        ]);

        (require database_path('migrations/2024_01_01_000032_delete_essay_questions.php'))->up();

        $this->assertDatabaseMissing('questions', ['id' => $essay->id]);
        $this->assertDatabaseMissing('questions', ['id' => $onlyEssay->id]);
        $this->assertDatabaseMissing('question_versions', ['question_id' => $essay->id]);
        $this->assertDatabaseHas('questions', ['id' => $mcq->id]);
        $this->assertDatabaseHas('questions', ['id' => $trueFalse->id]);

        // The mixed set keeps its other two questions, renumbered 1 and 2.
        $this->assertSame(2, $mixed->fresh()->question_count);
        $this->assertSame(
            [$mcq->id => 1, $trueFalse->id => 2],
            GeneratedSetQuestion::where('generated_set_id', $mixed->id)->pluck('position', 'question_id')->all(),
        );
        // The set that only held an essay is gone.
        $this->assertDatabaseMissing('generated_sets', ['id' => $emptied->id]);

        $this->assertDatabaseHas('audit_logs', ['action' => 'question.essays_deleted']);

        // The repaired set still opens and downloads.
        $this->actingAs($this->superadmin)->getJson("/api/v1/question-sets/{$mixed->id}")->assertOk()->assertJsonCount(2, 'data.questions');
        $this->actingAs($this->superadmin)->get("/api/v1/question-sets/{$mixed->id}/export")->assertOk();
    }
}
