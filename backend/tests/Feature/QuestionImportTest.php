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
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/**
 * Bulk upload from Word: the document is read, each question's type and
 * answer are worked out, problems are reported, and confirmed questions all
 * land in Pending review for the author's own directorate.
 */
class QuestionImportTest extends TestCase
{
    use RefreshDatabase;

    private Directorate $directorate;

    private JobRole $lineman;

    private Subject $safety;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->directorate = Directorate::factory()->create();
        $this->lineman = JobRole::factory()->create(['directorate_id' => $this->directorate->id]);
        $this->safety = Subject::factory()->create(['job_role_id' => $this->lineman->id]);
        $this->admin = User::factory()->create(['role' => UserRole::Examiner, 'directorate_id' => $this->directorate->id]);
    }

    private function docx(array $paragraphs, string $name = 'questions.docx'): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'docx');
        file_put_contents($path, Docx::build($paragraphs));

        return new UploadedFile($path, $name, null, null, true);
    }

    private function preview(UploadedFile $file, ?User $as = null)
    {
        return $this->actingAs($as ?? $this->admin)->post('/api/v1/questions/import/preview', [
            'job_role_id' => $this->lineman->id,
            'subject_id' => $this->safety->id,
            'difficulty' => 'medium',
            'file' => $file,
        ], ['Accept' => 'application/json']);
    }

    public function test_typed_questions_are_read_with_their_answers(): void
    {
        $response = $this->preview($this->docx([
            'Safety questions',                     // a title: ignored
            '1. What must you wear when working at height?',
            'A. A safety harness',
            'B. Nothing',
            'Answer: A',
            '2. The earth conductor is green and yellow.',
            'Answer: True',
            '3. Which voltage do 11 kV feeders carry?',
            'A. 230 V',
            'B. 11,000 V *',
            'Marks: 2',
            'Difficulty: hard',
            '4. Earthing a line before work discharges stored energy.',
            'Answer: True',
            'Explanation: Stored and induced charge can still kill.',
            '5. Explain why a line is earthed before work.',
            'Answer: It discharges stored energy.',
        ]))->assertOk();

        $questions = $response->json('data.questions');
        $this->assertSame(['total' => 5, 'ready' => 4, 'with_problems' => 1], $response->json('data.summary'));

        $this->assertSame('mcq', $questions[0]['question_type']);
        $this->assertSame('A', $questions[0]['correct_answer']);
        $this->assertSame(['A', 'B'], array_column($questions[0]['options'], 'key'));

        $this->assertSame('true_false', $questions[1]['question_type']);
        $this->assertSame('true', $questions[1]['correct_answer']);

        // The * marks the answer and is removed from the option text.
        $this->assertSame('B', $questions[2]['correct_answer']);
        $this->assertSame('11,000 V', $questions[2]['options'][1]['text']);
        // An old "Marks: 2" line is skipped: not marks, not part of the question.
        $this->assertArrayNotHasKey('marks', $questions[2]);
        $this->assertStringNotContainsString('Marks', $questions[2]['question_text']);
        $this->assertSame('hard', $questions[2]['difficulty']);

        $this->assertSame('Stored and induced charge can still kill.', $questions[3]['explanation']);

        // Written-answer (essay) questions aren't used: reported, never sent.
        $this->assertNull($questions[4]['correct_answer']);
        $this->assertStringStartsWith('Written-answer questions aren\'t used.', $questions[4]['errors'][0]);

        $this->assertSame(0, Question::count());               // preview saves nothing
    }

    public function test_words_automatic_numbering_is_understood(): void
    {
        $questions = $this->preview($this->docx([
            ['text' => 'What colour is the earth conductor?', 'list' => ['id' => '1', 'level' => 0]],
            ['text' => 'Red', 'list' => ['id' => '2', 'level' => 0]],
            ['text' => 'Green and yellow', 'list' => ['id' => '2', 'level' => 0]],
            'Answer: B',
            ['text' => 'Which PPE protects the eyes?', 'list' => ['id' => '1', 'level' => 0]],
            ['text' => 'Goggles', 'list' => ['id' => '1', 'level' => 1]],
            ['text' => 'Gloves', 'list' => ['id' => '1', 'level' => 1]],
            'Answer: Goggles',
        ]))->assertOk()->json('data.questions');

        $this->assertCount(2, $questions);
        $this->assertSame(['A', 'B'], array_column($questions[0]['options'], 'key'));
        $this->assertSame('B', $questions[0]['correct_answer']);
        // Answer given as the option's text.
        $this->assertSame('A', $questions[1]['correct_answer']);
    }

    public function test_problems_are_reported_per_question(): void
    {
        $response = $this->preview($this->docx([
            '1. Which is a conductor?',
            'A. Copper',
            'B. Rubber',
            'Answer: D',
            '2. Name one item of PPE.',
            '3. Copper conducts electricity.',
            'Answer: True',
        ]))->assertOk();

        $questions = $response->json('data.questions');
        $this->assertSame(['total' => 3, 'ready' => 1, 'with_problems' => 2], $response->json('data.summary'));
        $this->assertSame(['The answer "D" isn\'t one of the options (A, B).'], $questions[0]['errors']);
        $this->assertStringStartsWith('No answer found.', $questions[1]['errors'][0]);
        $this->assertSame([], $questions[2]['errors']);
    }

    public function test_only_word_documents_with_questions_are_accepted(): void
    {
        $this->preview(UploadedFile::fake()->createWithContent('questions.pdf', '%PDF-1.4'))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['file' => 'Upload a Word document saved as .docx.']);

        $this->preview(UploadedFile::fake()->createWithContent('questions.docx', 'not really a zip'))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['file']);

        $this->preview($this->docx(['Just a title, no questions']))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['file']);
    }

    public function test_confirmed_questions_all_go_to_pending_review(): void
    {
        $questions = $this->preview($this->docx([
            '1. What must you wear when working at height?',
            'A. A safety harness',
            'B. Nothing',
            'Answer: A',
            '2. Copper conducts electricity.',
            'Answer: True',
        ]))->json('data.questions');

        $this->actingAs($this->admin)->postJson('/api/v1/questions/import', [
            'job_role_id' => $this->lineman->id,
            'subject_id' => $this->safety->id,
            'file_name' => 'questions.docx',
            'questions' => $questions,
        ])->assertCreated()->assertJsonPath('message', '2 questions were sent for approval.');

        $saved = Question::with('currentVersion')->orderBy('id')->get();
        $this->assertCount(2, $saved);
        foreach ($saved as $question) {
            $this->assertSame(QuestionStatus::Pending, $question->status);
            $this->assertSame($this->admin->id, $question->created_by);
            $this->assertSame($this->directorate->id, $question->directorate_id);
            $this->assertSame($this->safety->id, $question->subject_id);
            $this->assertNotNull($question->submitted_at);
        }
        $this->assertSame('A', $saved[0]->currentVersion->correct_answer);
        $this->assertSame('true', $saved[1]->currentVersion->correct_answer);
        $this->assertDatabaseHas('audit_logs', ['action' => 'question.imported', 'user_id' => $this->admin->id]);

        // A superadmin of the directorate now sees them waiting.
        $superadmin = User::factory()->create(['role' => UserRole::Moderator, 'directorate_id' => $this->directorate->id]);
        $this->actingAs($superadmin)->getJson('/api/v1/questions/approval-queue')->assertJsonCount(2, 'data');
    }

    public function test_an_invalid_answer_is_refused_and_nothing_is_saved(): void
    {
        $this->actingAs($this->admin)->postJson('/api/v1/questions/import', [
            'job_role_id' => $this->lineman->id,
            'subject_id' => $this->safety->id,
            'questions' => [
                ['question_text' => 'Fine', 'question_type' => 'true_false', 'correct_answer' => 'true', 'difficulty' => 'easy'],
                [
                    'question_text' => 'Broken', 'question_type' => 'mcq', 'correct_answer' => 'C', 'difficulty' => 'easy',
                    'options' => [['key' => 'A', 'text' => 'One'], ['key' => 'B', 'text' => 'Two']],
                ],
            ],
        ])->assertStatus(422)->assertJsonValidationErrors(['questions.1.correct_answer']);

        $this->assertSame(0, Question::count());
    }

    public function test_questions_go_only_to_the_authors_own_directorate(): void
    {
        $elsewhere = JobRole::factory()->create();
        $file = $this->docx(['1. Copper conducts electricity.', 'Answer: True']);

        $this->actingAs($this->admin)->post('/api/v1/questions/import/preview', [
            'job_role_id' => $elsewhere->id,
            'subject_id' => Subject::factory()->create(['job_role_id' => $elsewhere->id])->id,
            'difficulty' => 'easy',
            'file' => $file,
        ], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['job_role_id' => 'Choose a job role from your directorate.']);
    }

    public function test_it_admins_cannot_upload_questions(): void
    {
        $this->preview($this->docx(['1. Copper conducts electricity.', 'Answer: True']), User::factory()->superadmin()->create())
            ->assertStatus(403);
    }

    public function test_the_sample_document_reads_back_cleanly(): void
    {
        $response = $this->actingAs($this->admin)->get('/api/v1/questions/import/template')->assertOk();
        $this->assertStringContainsString('question-upload-sample.docx', $response->headers->get('Content-Disposition'));

        $path = tempnam(sys_get_temp_dir(), 'docx');
        file_put_contents($path, $response->getContent());

        $summary = $this->preview(new UploadedFile($path, 'sample.docx', null, null, true))->json('data.summary');
        $this->assertSame(['total' => 4, 'ready' => 4, 'with_problems' => 0], $summary);
    }
}
