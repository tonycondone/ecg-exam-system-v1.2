<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Directorate;
use App\Models\JobRole;
use App\Models\Question;
use App\Models\QuestionVersion;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Random question sets: only a superadmin draws them, only from approved
 * questions in their own directorate, and only they can see them (with the
 * answer key, as frozen when the set was drawn).
 */
class QuestionSetAccessTest extends TestCase
{
    use RefreshDatabase;

    private Directorate $directorate;

    private JobRole $jobRole;

    private Subject $safety;

    private User $superadmin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->directorate = Directorate::factory()->create();
        $this->jobRole = JobRole::factory()->create(['directorate_id' => $this->directorate->id]);
        $this->safety = Subject::factory()->create(['job_role_id' => $this->jobRole->id]);
        $this->superadmin = User::factory()->create([
            'role' => UserRole::Moderator,
            'directorate_id' => $this->directorate->id,
        ]);
    }

    /**
     * Approved questions of one difficulty (medium unless said otherwise).
     */
    private function approvedQuestions(int $count, array $attributes = [], string $difficulty = 'medium'): void
    {
        $questions = Question::factory()->approved()->count($count)->create(array_merge([
            'directorate_id' => $this->directorate->id,
            'job_role_id' => $this->jobRole->id,
            'subject_id' => $this->safety->id,
        ], $attributes));
        QuestionVersion::whereIn('question_id', $questions->pluck('id'))->update(['difficulty' => $difficulty]);
    }

    private function draw(User $user, array $payload = [])
    {
        return $this->actingAs($user)->postJson('/api/v1/question-sets/generate', array_merge([
            'job_role_id' => $this->jobRole->id,
            'counts' => ['medium' => 3],
        ], $payload));
    }

    public function test_superadmin_draws_a_random_set_of_approved_questions(): void
    {
        $this->approvedQuestions(5);
        Question::factory()->count(4)->create([ // drafts are never drawn
            'directorate_id' => $this->directorate->id,
            'job_role_id' => $this->jobRole->id,
            'subject_id' => $this->safety->id,
        ]);

        $response = $this->draw($this->superadmin)->assertCreated();

        $questions = $response->json('data.questions');
        $this->assertCount(3, $questions);
        $this->assertCount(3, array_unique(array_column($questions, 'question_id')));
        $approvedIds = Question::where('status', 'approved')->pluck('id')->all();
        foreach ($questions as $question) {
            $this->assertContains($question['question_id'], $approvedIds);
            $this->assertSame('A', $question['correct_answer']); // marking scheme included
        }
        $this->assertDatabaseHas('audit_logs', ['action' => 'question_set.generated']);
    }

    public function test_a_set_can_be_narrowed_to_one_subject(): void
    {
        $this->approvedQuestions(2);
        $electrical = Subject::factory()->create(['job_role_id' => $this->jobRole->id]);
        $this->approvedQuestions(3, ['subject_id' => $electrical->id]);

        $questions = $this->draw($this->superadmin, ['subject_id' => $electrical->id])
            ->assertCreated()
            ->json('data.questions');

        $electricalIds = Question::where('subject_id', $electrical->id)->pluck('id')->all();
        $this->assertEqualsCanonicalizing($electricalIds, array_column($questions, 'question_id'));
    }

    public function test_drawing_more_than_the_bank_holds_is_refused_with_the_count(): void
    {
        $this->approvedQuestions(2);

        $this->draw($this->superadmin, ['counts' => ['medium' => 5]])
            ->assertStatus(422)
            ->assertJsonPath('message', "Not enough approved questions for {$this->jobRole->name}: you asked for 5 medium (only 2 approved).");
    }

    public function test_a_set_is_drawn_by_difficulty_easy_first_then_medium_then_hard(): void
    {
        $this->approvedQuestions(6, [], 'easy');
        $this->approvedQuestions(4, [], 'medium');
        $this->approvedQuestions(3, [], 'hard');

        $questions = $this->draw($this->superadmin, ['counts' => ['easy' => 3, 'medium' => 2, 'hard' => 1]])
            ->assertCreated()
            ->assertJsonPath('data.question_count', 6)
            ->json('data.questions');

        $this->assertSame(
            ['easy', 'easy', 'easy', 'medium', 'medium', 'hard'],
            array_column($questions, 'difficulty'),
        );
        $this->assertCount(6, array_unique(array_column($questions, 'question_id')));
    }

    public function test_every_difficulty_that_is_short_is_named_and_nothing_is_drawn(): void
    {
        $this->approvedQuestions(30, [], 'easy');
        $this->approvedQuestions(9, [], 'hard');

        $this->draw($this->superadmin, ['counts' => ['easy' => 30, 'medium' => 15, 'hard' => 12]])
            ->assertStatus(422)
            ->assertJsonPath('message', "Not enough approved questions for {$this->jobRole->name}: you asked for 15 medium (only 0 approved), 12 hard (only 9 approved).");

        $this->assertDatabaseCount('generated_sets', 0);
    }

    public function test_a_set_needs_at_least_one_question(): void
    {
        $this->approvedQuestions(3);

        $this->draw($this->superadmin, ['counts' => ['easy' => 0, 'medium' => 0, 'hard' => 0]])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['counts' => 'Ask for at least one question.']);
    }

    public function test_superadmins_see_how_many_approved_questions_each_difficulty_has(): void
    {
        $this->approvedQuestions(4, [], 'easy');
        $this->approvedQuestions(2, [], 'hard');
        Question::factory()->count(5)->create([ // drafts don't count
            'directorate_id' => $this->directorate->id,
            'job_role_id' => $this->jobRole->id,
            'subject_id' => $this->safety->id,
        ]);

        $this->actingAs($this->superadmin)
            ->getJson("/api/v1/question-sets/available?job_role_id={$this->jobRole->id}")
            ->assertOk()
            ->assertJsonPath('data', ['easy' => 4, 'medium' => 0, 'hard' => 2]);

        $admin = User::factory()->create(['role' => UserRole::Examiner, 'directorate_id' => $this->directorate->id]);
        $this->actingAs($admin)
            ->getJson("/api/v1/question-sets/available?job_role_id={$this->jobRole->id}")
            ->assertStatus(403);
    }

    public function test_only_superadmins_can_draw_or_list_sets(): void
    {
        $this->approvedQuestions(3);

        foreach ([User::factory()->superadmin()->create(), User::factory()->create(['role' => UserRole::Examiner, 'directorate_id' => $this->directorate->id])] as $user) {
            $this->draw($user)->assertStatus(403);
            $this->actingAs($user)->getJson('/api/v1/question-sets')->assertStatus(403);
        }
    }

    public function test_superadmins_draw_only_from_their_own_directorate(): void
    {
        $other = User::factory()->create(['role' => UserRole::Moderator]); // another directorate
        $this->approvedQuestions(3);

        $this->draw($other)->assertStatus(422)->assertJsonValidationErrors([
            'job_role_id' => 'Choose a job role from your directorate.',
        ]);
    }

    public function test_sets_are_private_to_their_directorates_superadmins(): void
    {
        $this->approvedQuestions(3);
        $setId = $this->draw($this->superadmin)->json('data.id');

        $this->actingAs($this->superadmin)->getJson("/api/v1/question-sets/{$setId}")->assertOk();
        $this->actingAs($this->superadmin)->getJson('/api/v1/question-sets')->assertOk()->assertJsonPath('data.0.id', $setId);

        $outsider = User::factory()->create(['role' => UserRole::Moderator]);
        $this->actingAs($outsider)->getJson("/api/v1/question-sets/{$setId}")->assertStatus(403);
        $this->actingAs($outsider)->getJson('/api/v1/question-sets')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_a_set_downloads_as_a_word_paper_with_the_answer_key_on_its_own_page(): void
    {
        $this->approvedQuestions(2);
        $set = $this->draw($this->superadmin, ['counts' => ['medium' => 2]])->json('data');

        $response = $this->actingAs($this->superadmin)->get("/api/v1/question-sets/{$set['id']}/export")->assertOk();
        $this->assertSame(
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            $response->headers->get('Content-Type'),
        );
        $this->assertStringContainsString("question-set-{$set['id']}.docx", $response->headers->get('Content-Disposition'));

        // Read the document back.
        $path = tempnam(sys_get_temp_dir(), 'set');
        file_put_contents($path, $response->getContent());
        $lines = array_column(\App\Services\QuestionImport\Docx::paragraphs($path), 'text');
        $text = implode("\n", $lines);

        $first = $set['questions'][0];
        $this->assertStringContainsString("{$this->jobRole->name} question paper", $text);
        $this->assertStringContainsString('1. ' . $first['question_text'], $text);
        $this->assertStringContainsString('Staff ID:', $text);

        // The answer key comes after the questions, starting on a new page.
        $keyAt = array_search('Answer key', $lines, true);
        $this->assertNotFalse($keyAt);
        $this->assertGreaterThan(array_search('1. ' . $first['question_text'], $lines, true), $keyAt);
        $this->assertStringNotContainsString('mark', strtolower(implode(' ', array_slice($lines, 0, $keyAt))));
        $this->assertStringContainsString('<w:pageBreakBefore/>', $this->documentXml($response->getContent()));
        $this->assertContains('1. A. ' . $first['options'][0]['text'], array_slice($lines, $keyAt));

        $this->assertDatabaseHas('audit_logs', ['action' => 'question_set.exported', 'entity_id' => $set['id']]);
    }

    public function test_only_the_directorates_superadmins_can_download_a_set(): void
    {
        $this->approvedQuestions(1);
        $setId = $this->draw($this->superadmin, ['counts' => ['medium' => 1]])->json('data.id');

        $this->actingAs(User::factory()->create(['role' => UserRole::Moderator]))
            ->getJson("/api/v1/question-sets/{$setId}/export")->assertStatus(403);
        $this->actingAs(User::factory()->create(['role' => UserRole::Examiner, 'directorate_id' => $this->directorate->id]))
            ->getJson("/api/v1/question-sets/{$setId}/export")->assertStatus(403);
    }

    /**
     * The raw document XML (stored entries, as our writer produces).
     */
    private function documentXml(string $docx): string
    {
        $start = strpos($docx, '<w:document');

        return substr($docx, $start, strpos($docx, '</w:document>', $start) - $start);
    }

    public function test_a_set_keeps_the_question_version_it_was_drawn_with(): void
    {
        $this->approvedQuestions(1);
        $set = $this->draw($this->superadmin, ['counts' => ['medium' => 1]])->json('data');
        $original = $set['questions'][0]['question_text'];

        // Editing the question afterwards creates a new version...
        $question = Question::find($set['questions'][0]['question_id']);
        $this->actingAs($this->superadmin)->putJson("/api/v1/questions/{$question->id}", [
            'question_text' => 'Rewritten after the set was drawn',
            'question_type' => 'true_false',
            'correct_answer' => 'true',
            'difficulty' => 'easy',
        ])->assertOk();

        // ...but the set still shows what was drawn.
        $this->actingAs($this->superadmin)->getJson("/api/v1/question-sets/{$set['id']}")
            ->assertOk()
            ->assertJsonPath('data.questions.0.question_text', $original);
    }
}
