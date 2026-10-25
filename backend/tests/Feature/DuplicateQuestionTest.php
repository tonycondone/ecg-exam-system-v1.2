<?php

namespace Tests\Feature;

use App\Enums\QuestionStatus;
use App\Enums\UserRole;
use App\Models\Directorate;
use App\Models\JobRole;
use App\Models\Question;
use App\Models\Subject;
use App\Models\User;
use App\Services\QuestionImport\Docx;
use App\Services\QuestionService;
use App\Support\QuestionText;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/**
 * The same question can't be in a job role's bank twice: writing, editing,
 * bulk upload and restoring are all checked. Case, spacing and the closing
 * punctuation don't make a question different. Rejected and archived
 * questions don't count, and admins aren't told about questions they can't see.
 */
class DuplicateQuestionTest extends TestCase
{
    use RefreshDatabase;

    private Directorate $directorate;

    private JobRole $lineman;

    private Subject $safety;

    private User $admin;

    private User $superadmin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->directorate = Directorate::factory()->create();
        $this->lineman = JobRole::factory()->create(['directorate_id' => $this->directorate->id]);
        $this->safety = Subject::factory()->create(['job_role_id' => $this->lineman->id]);
        $this->admin = User::factory()->create(['role' => UserRole::Examiner, 'directorate_id' => $this->directorate->id]);
        $this->superadmin = User::factory()->create(['role' => UserRole::Moderator, 'directorate_id' => $this->directorate->id]);
    }

    private function payload(string $text, array $overrides = []): array
    {
        return array_merge([
            'directorate_id' => $this->directorate->id,
            'job_role_id' => $this->lineman->id,
            'subject_id' => $this->safety->id,
            'question_text' => $text,
            'question_type' => 'true_false',
            'correct_answer' => 'true',
            'difficulty' => 'easy',
        ], $overrides);
    }

    private function write(User $author, string $text, array $overrides = [])
    {
        return $this->actingAs($author)->postJson('/api/v1/questions', $this->payload($text, $overrides));
    }

    /**
     * A question in the bank, through the real service, in the given status.
     */
    private function inBank(string $text, QuestionStatus $status = QuestionStatus::Approved, ?User $author = null): Question
    {
        $service = app(QuestionService::class);
        $question = $service->create($this->payload($text), $author ?? $this->admin);
        if ($status === QuestionStatus::Draft) {
            return $question;
        }
        $question = $service->submit($question, $author ?? $this->admin);
        if ($status === QuestionStatus::Pending) {
            return $question;
        }
        if ($status === QuestionStatus::Rejected) {
            return $service->reject($question, $this->superadmin, 'Not clear.');
        }
        $question = $service->approve($question, $this->superadmin);

        return $status === QuestionStatus::Archived ? $service->archive($question, $this->superadmin) : $question;
    }

    public function test_case_spacing_and_closing_punctuation_are_ignored(): void
    {
        $this->assertSame(
            QuestionText::key('What does PPE stand for?'),
            QuestionText::key("  what does   PPE\nstand for "),
        );
        $this->assertNotSame(QuestionText::key('What does PPE stand for?'), QuestionText::key('What is PPE?'));
    }

    public function test_writing_a_question_already_in_the_bank_is_refused(): void
    {
        $existing = $this->inBank('The earth wire is green and yellow.');

        $this->write($this->admin, 'the earth wire is  GREEN and yellow')
            ->assertStatus(422)
            ->assertJsonValidationErrors([
                'question_text' => "This question is already in the bank (question {$existing->id}, approved).",
            ]);

        $this->assertSame(1, Question::count());
    }

    public function test_draft_and_pending_questions_count_but_rejected_and_archived_do_not(): void
    {
        $this->inBank('Draft question text.', QuestionStatus::Draft);
        $this->inBank('Pending question text.', QuestionStatus::Pending);
        $this->inBank('Rejected question text.', QuestionStatus::Rejected);
        $this->inBank('Archived question text.', QuestionStatus::Archived);

        $this->write($this->admin, 'Draft question text.')->assertStatus(422);
        $this->write($this->admin, 'Pending question text.')->assertStatus(422);
        $this->write($this->admin, 'Rejected question text.')->assertCreated();
        $this->write($this->admin, 'Archived question text.')->assertCreated();
    }

    public function test_the_same_text_is_allowed_in_another_job_role(): void
    {
        $this->inBank('Always test before you touch.');
        $other = JobRole::factory()->create(['directorate_id' => $this->directorate->id]);
        $subject = Subject::factory()->create(['job_role_id' => $other->id]);

        $this->write($this->admin, 'Always test before you touch.', ['job_role_id' => $other->id, 'subject_id' => $subject->id])
            ->assertCreated();
    }

    public function test_admins_are_not_told_which_question_another_admin_wrote(): void
    {
        $colleague = User::factory()->create(['role' => UserRole::Examiner, 'directorate_id' => $this->directorate->id]);
        $this->inBank('Overhead lines are treated as live.', QuestionStatus::Pending, $colleague);

        $this->write($this->admin, 'Overhead lines are treated as live.')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['question_text' => 'This question is already in the bank for this job role.']);

        // A superadmin can open it, so they are told which one.
        $this->write($this->superadmin, 'Overhead lines are treated as live.')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['question_text' => 'already in the bank (question']);
    }

    public function test_a_superadmin_is_not_told_about_someone_elses_draft(): void
    {
        $this->inBank('Meter readers carry ECG identification.', QuestionStatus::Draft);

        // Still a duplicate, but drafts are private to their author.
        $this->write($this->superadmin, 'Meter readers carry ECG identification.')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['question_text' => 'This question is already in the bank for this job role.']);
    }

    public function test_editing_a_question_into_another_ones_text_is_refused_but_keeping_its_own_is_fine(): void
    {
        $this->inBank('First question text.');
        $mine = $this->inBank('Second question text.', QuestionStatus::Draft);

        $this->actingAs($this->admin)->putJson("/api/v1/questions/{$mine->id}", $this->payload('FIRST question text'))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['question_text']);

        $this->actingAs($this->admin)->putJson("/api/v1/questions/{$mine->id}", $this->payload('Second question text.', ['difficulty' => 'hard']))
            ->assertOk();
    }

    public function test_an_edited_question_is_checked_against_its_new_text(): void
    {
        $question = $this->inBank('Old wording.', QuestionStatus::Draft);
        $this->actingAs($this->admin)->putJson("/api/v1/questions/{$question->id}", $this->payload('New wording.'))->assertOk();

        $this->write($this->admin, 'Old wording.')->assertCreated();
        $this->write($this->admin, 'New wording.')->assertStatus(422);
    }

    public function test_an_archived_question_cant_be_restored_over_a_newer_copy(): void
    {
        $archived = $this->inBank('Inspect PPE before use.', QuestionStatus::Archived);
        $this->inBank('Inspect PPE before use.');

        $this->actingAs($this->superadmin)->postJson("/api/v1/questions/{$archived->id}/restore")
            ->assertStatus(422)
            ->assertJsonPath('message', 'This question can\'t be restored: the same question is already in the bank for this job role.');
        $this->assertSame(QuestionStatus::Archived, $archived->fresh()->status);
    }

    private function preview(array $paragraphs)
    {
        $path = tempnam(sys_get_temp_dir(), 'docx');
        file_put_contents($path, Docx::build($paragraphs));

        return $this->actingAs($this->admin)->post('/api/v1/questions/import/preview', [
            'job_role_id' => $this->lineman->id,
            'subject_id' => $this->safety->id,
            'difficulty' => 'medium',
            'file' => new UploadedFile($path, 'questions.docx', null, null, true),
        ], ['Accept' => 'application/json']);
    }

    public function test_the_upload_preview_marks_questions_already_in_the_bank_or_repeated_in_the_document(): void
    {
        $existing = $this->inBank('Water is a good insulator.');

        $response = $this->preview([
            '1. Water is a good insulator',
            'Answer: False',
            '2. Rubber is an insulator.',
            'Answer: True',
            '3. RUBBER is an insulator',
            'Answer: True',
        ])->assertOk();

        $questions = $response->json('data.questions');
        $this->assertSame(["This question is already in the bank (question {$existing->id}, approved)."], $questions[0]['errors']);
        $this->assertSame([], $questions[1]['errors']);
        $this->assertSame(['This is the same as question 2 in this document.'], $questions[2]['errors']);
        $this->assertSame(['total' => 3, 'ready' => 1, 'with_problems' => 2], $response->json('data.summary'));
    }

    public function test_saving_an_upload_rechecks_for_duplicates(): void
    {
        $this->inBank('Water is a good insulator.');
        $question = ['question_type' => 'true_false', 'correct_answer' => 'false', 'difficulty' => 'easy'];

        $this->actingAs($this->admin)->postJson('/api/v1/questions/import', [
            'job_role_id' => $this->lineman->id,
            'subject_id' => $this->safety->id,
            'questions' => [
                ['question_text' => 'Dry wood is a conductor.', ...$question],
                ['question_text' => 'dry wood is a conductor', ...$question],
                ['question_text' => 'Water is a good insulator!', ...$question],
            ],
        ])->assertStatus(422)->assertJsonValidationErrors([
            'questions.1.question_text' => 'Question 2 is the same as question 1.',
            'questions.2.question_text' => 'Question 3: this question is already in the bank',
        ]);

        $this->assertSame(1, Question::count());
    }
}
