<?php

namespace Tests\Feature;

use App\Models\Candidate;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\QuizInvitation;
use App\Models\User;
use App\Support\Xlsx;
use App\Support\ZipFile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/**
 * Quizzes (phase 2a): candidates added from an Excel or CSV list, previewed
 * first, one record per email across quizzes.
 */
class QuizCandidateTest extends TestCase
{
    use RefreshDatabase;

    private Quiz $quiz;

    private User $moderator;

    protected function setUp(): void
    {
        parent::setUp();

        $this->quiz = Quiz::factory()->create();
        $this->moderator = User::factory()->moderator()->create(['directorate_id' => $this->quiz->directorate_id]);
    }

    private function xlsx(array $rows): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('candidates.xlsx', Xlsx::build($rows));
    }

    private function preview(UploadedFile $file, ?User $user = null)
    {
        return $this->actingAs($user ?? $this->moderator)
            ->post("/api/v1/quizzes/{$this->quiz->id}/candidates/preview", ['file' => $file], ['Accept' => 'application/json']);
    }

    private function add(array $candidates, ?User $user = null)
    {
        return $this->actingAs($user ?? $this->moderator)
            ->postJson("/api/v1/quizzes/{$this->quiz->id}/candidates", ['candidates' => $candidates]);
    }

    public function test_preview_reads_the_list_and_flags_problems_without_saving(): void
    {
        $known = Candidate::factory()->create(['email' => 'kofi@example.com']);
        $onQuiz = Candidate::factory()->create(['email' => 'esi@example.com']);
        QuizInvitation::create(['quiz_id' => $this->quiz->id, 'candidate_id' => $onQuiz->id, 'imported_by' => $this->moderator->id]);

        $response = $this->preview($this->xlsx([
            ['Email Address', 'Full Name', 'Mobile', 'Staff No'],
            ['AMA@Example.com ', 'Ama  Mensah', '0241234567', 'ECG-1'],
            ['kofi@example.com', 'Kofi Boateng', '', ''],
            ['', 'No Email', '', ''],
            ['not-an-email', 'Bad Email', '', ''],
            ['ama@example.com', 'Ama Again', '', ''],
            ['esi@example.com', 'Esi Owusu', '', ''],
            ['yaw@example.com', '', 'abc', ''],
        ]))->assertOk();

        $response->assertJsonPath('data.summary', ['total' => 7, 'ready' => 2, 'with_problems' => 5]);
        $rows = $response->json('data.candidates');

        $this->assertSame(['row' => 2, 'name' => 'Ama Mensah', 'email' => 'ama@example.com', 'phone' => '0241234567', 'staff_id' => 'ECG-1', 'errors' => [], 'known' => false], $rows[0]);
        $this->assertTrue($rows[1]['known']);
        $this->assertSame([], $rows[1]['errors']);
        $this->assertSame(['The email is missing.'], $rows[2]['errors']);
        $this->assertSame(['"not-an-email" is not a valid email address.'], $rows[3]['errors']);
        $this->assertSame(['Same email as row 2.'], $rows[4]['errors']);
        $this->assertSame(['Already on this quiz.'], $rows[5]['errors']);
        $this->assertSame(['The name is missing.', '"abc" is not a valid phone number.'], $rows[6]['errors']);

        $this->assertSame(1, $this->quiz->invitations()->count());
        $this->assertNull(Candidate::where('email', 'ama@example.com')->first());
        $this->assertSame($known->name, $known->fresh()->name);
    }

    public function test_reads_a_workbook_saved_by_excel(): void
    {
        // As Excel writes it: shared strings, a phone typed as a number
        // (stored in E notation), and a gap where column C is empty.
        $main = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
        $workbook = ZipFile::build([
            'xl/workbook.xml' => '<workbook xmlns="' . $main . '" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="List" sheetId="1" r:id="rId3"/></sheets></workbook>',
            'xl/_rels/workbook.xml.rels' => '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId3" Type="worksheet" Target="worksheets/sheet7.xml"/></Relationships>',
            'xl/sharedStrings.xml' => '<sst xmlns="' . $main . '"><si><t>Name</t></si><si><t>Email</t></si><si><t>Staff ID</t></si><si><t>Phone</t></si>'
                . '<si><r><t>Kwame </t></r><r><t>Asante</t></r></si><si><t>kwame@example.com</t></si></sst>',
            'xl/worksheets/sheet7.xml' => '<worksheet xmlns="' . $main . '"><sheetData>'
                . '<row r="1"><c r="A1" t="s"><v>0</v></c><c r="B1" t="s"><v>1</v></c><c r="D1" t="s"><v>2</v></c><c r="E1" t="s"><v>3</v></c></row>'
                . '<row r="3"><c r="A3" t="s"><v>4</v></c><c r="B3" t="s"><v>5</v></c><c r="E3"><v>2.33241234567E+11</v></c></row>'
                . '</sheetData></worksheet>',
        ]);

        $this->preview(UploadedFile::fake()->createWithContent('list.xlsx', $workbook))
            ->assertOk()
            ->assertJsonPath('data.candidates.0.row', 3)
            ->assertJsonPath('data.candidates.0.name', 'Kwame Asante')
            ->assertJsonPath('data.candidates.0.email', 'kwame@example.com')
            ->assertJsonPath('data.candidates.0.phone', '233241234567')
            ->assertJsonPath('data.candidates.0.staff_id', null);
    }

    public function test_reads_a_csv_file(): void
    {
        $csv = "\xEF\xBB\xBFName;Email;Phone\r\n\"Mensah, Ama\";ama@example.com;024 123 4567\r\n";

        $this->preview(UploadedFile::fake()->createWithContent('list.csv', $csv))
            ->assertOk()
            ->assertJsonPath('data.candidates.0.name', 'Mensah, Ama')
            ->assertJsonPath('data.candidates.0.phone', '024 123 4567');
    }

    public function test_preview_explains_an_unusable_file(): void
    {
        $this->preview($this->xlsx([['First', 'Last'], ['Ama', 'Mensah']]))
            ->assertUnprocessable()
            ->assertJsonPath('errors.file.0', 'The first row must have the headings Name and Email (missing: Name, Email). Download the template to see the layout.');

        $this->preview(UploadedFile::fake()->createWithContent('list.xlsx', 'not a workbook'))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('file');

        $this->preview(UploadedFile::fake()->create('list.pdf', 10))
            ->assertUnprocessable()
            ->assertJsonPath('errors.file.0', 'Upload an Excel workbook (.xlsx) or a .csv file.');
    }

    public function test_adds_candidates_reusing_known_people(): void
    {
        $known = Candidate::factory()->create(['email' => 'kofi@example.com', 'name' => 'Kofi B', 'phone' => '0200000000']);

        $this->add([
            ['row' => 2, 'name' => 'Ama Mensah', 'email' => 'Ama@Example.com', 'phone' => '0241234567', 'staff_id' => null],
            ['row' => 3, 'name' => 'Kofi Boateng', 'email' => 'kofi@example.com', 'phone' => null, 'staff_id' => 'ECG-9'],
        ])->assertCreated()->assertJsonPath('data.added', 2)->assertJsonPath('message', '2 candidates were added.');

        $this->assertSame(2, $this->quiz->invitations()->count());
        $this->assertSame(2, Candidate::count());
        $this->assertSame('ama@example.com', Candidate::where('name', 'Ama Mensah')->value('email'));

        $known->refresh();
        $this->assertSame('Kofi Boateng', $known->name);
        $this->assertSame('0200000000', $known->phone); // not erased by an empty cell
        $this->assertSame('ECG-9', $known->staff_id);

        $invitation = $this->quiz->invitations()->first();
        $this->assertSame(QuizInvitation::EMAIL_NOT_SENT, $invitation->email_status);
        $this->assertNull($invitation->access_code_hash);
        $this->assertDatabaseHas('audit_logs', ['action' => 'quiz.candidates_added']);
    }

    public function test_adding_rechecks_every_row(): void
    {
        $this->add([
            ['row' => 2, 'name' => 'Ama', 'email' => 'ama@example.com'],
            ['row' => 3, 'name' => '', 'email' => 'AMA@example.com'],
        ])->assertUnprocessable()
            ->assertJsonPath('errors.candidates', ['Row 3: The name is missing.', 'Row 3: Same email as row 2.']);

        $this->assertSame(0, Candidate::count());
    }

    public function test_lists_and_searches_candidates(): void
    {
        $this->add([
            ['name' => 'Yaw Darko', 'email' => 'yaw@example.com', 'staff_id' => 'ECG-77'],
            ['name' => 'Abena Ofori', 'email' => 'abena@example.com'],
        ])->assertCreated();

        $this->actingAs($this->moderator)->getJson("/api/v1/quizzes/{$this->quiz->id}/candidates")
            ->assertOk()
            ->assertJsonPath('data.0.candidate.name', 'Abena Ofori')
            ->assertJsonPath('data.1.candidate.name', 'Yaw Darko')
            ->assertJsonPath('data.0.email_status', 'not_sent')
            ->assertJsonPath('data.0.started', false)
            ->assertJsonMissingPath('data.0.access_code_hash');

        $this->actingAs($this->moderator)->getJson("/api/v1/quizzes/{$this->quiz->id}/candidates?search=ECG-77")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.candidate.email', 'yaw@example.com');
    }

    public function test_removes_a_candidate_who_has_not_started(): void
    {
        $this->add([['name' => 'Ama', 'email' => 'ama@example.com'], ['name' => 'Kofi', 'email' => 'kofi@example.com']]);
        [$ama, $kofi] = $this->quiz->invitations()->orderBy('id')->get()->all();
        QuizAttempt::forceCreate(['quiz_invitation_id' => $kofi->id, 'started_at' => now(), 'deadline_at' => now()->addHour()]);

        $this->actingAs($this->moderator)->deleteJson("/api/v1/quizzes/{$this->quiz->id}/candidates/{$ama->id}")
            ->assertOk()->assertJsonPath('message', 'Ama was removed from this quiz.');
        $this->actingAs($this->moderator)->deleteJson("/api/v1/quizzes/{$this->quiz->id}/candidates/{$kofi->id}")
            ->assertUnprocessable();

        $this->assertModelMissing($ama);
        $this->assertModelExists($kofi);
        $this->assertSame(2, Candidate::count()); // the person is kept
        $this->assertDatabaseHas('audit_logs', ['action' => 'quiz.candidate_removed']);
    }

    public function test_cannot_remove_through_another_quiz(): void
    {
        $this->add([['name' => 'Ama', 'email' => 'ama@example.com']]);
        $invitation = $this->quiz->invitations()->first();
        $other = Quiz::factory()->create(['generated_set_id' => $this->quiz->generated_set_id]);

        $this->actingAs($this->moderator)->deleteJson("/api/v1/quizzes/{$other->id}/candidates/{$invitation->id}")
            ->assertNotFound();
        $this->assertModelExists($invitation);
    }

    public function test_the_list_is_fixed_once_the_quiz_closes(): void
    {
        $this->quiz->update(['opens_at' => now()->subHours(3), 'closes_at' => now()->subHour()]);

        $this->add([['name' => 'Ama', 'email' => 'ama@example.com']])
            ->assertUnprocessable()
            ->assertJsonPath('errors.quiz.0', "This quiz has closed, so its candidate list can't change.");
    }

    public function test_only_the_quizzes_own_moderators_manage_candidates(): void
    {
        $otherModerator = User::factory()->moderator()->create();
        $examiner = User::factory()->examiner()->create(['directorate_id' => $this->quiz->directorate_id]);

        foreach ([$otherModerator, $examiner] as $user) {
            $this->actingAs($user)->getJson("/api/v1/quizzes/{$this->quiz->id}/candidates")->assertForbidden();
            $this->add([['name' => 'Ama', 'email' => 'ama@example.com']], $user)->assertForbidden();
            $this->preview($this->xlsx([['Name', 'Email'], ['Ama', 'ama@example.com']]), $user)->assertForbidden();
        }
    }

    public function test_template_is_a_readable_workbook(): void
    {
        $response = $this->actingAs($this->moderator)->get("/api/v1/quizzes/{$this->quiz->id}/candidates/template")->assertOk();
        $this->assertStringContainsString('candidates-template.xlsx', $response->headers->get('Content-Disposition'));

        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        file_put_contents($path, $response->getContent());
        $rows = Xlsx::rows($path);
        unlink($path);

        $this->assertSame(['Name', 'Email', 'Phone', 'Staff ID'], $rows[1]);
        $this->assertSame('0241234567', $rows[2][2]);
    }
}
