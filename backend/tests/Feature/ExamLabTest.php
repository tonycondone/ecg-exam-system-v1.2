<?php

namespace Tests\Feature;

use App\Models\Candidate;
use App\Models\GeneratedSetQuestion;
use App\Models\Question;
use App\Models\QuestionVersion;
use App\Models\Quiz;
use App\Models\QuizInvitation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * The invigilator's Exam lab: open / upcoming / completed-today lists, the
 * blocked-candidate alert, test-day notes, attendance and the session report.
 */
class ExamLabTest extends TestCase
{
    use RefreshDatabase;

    private const SPA = ['Referer' => 'http://localhost'];

    private Quiz $open;

    private User $moderator;

    private User $invigilator;

    protected function setUp(): void
    {
        parent::setUp();

        $this->open = $this->quiz('Line Technician test', now()->subMinutes(10), now()->addHours(2));
        $this->moderator = User::factory()->moderator()->create(['directorate_id' => $this->open->directorate_id]);
        $this->invigilator = User::factory()->invigilator()->create();
    }

    private function quiz(string $title, $opens, $closes): Quiz
    {
        $quiz = Quiz::factory()->create(['title' => $title, 'opens_at' => $opens, 'closes_at' => $closes, 'duration_minutes' => 30]);
        $version = QuestionVersion::where('question_id', Question::factory()->approved()->create()->id)->firstOrFail();
        GeneratedSetQuestion::create([
            'generated_set_id' => $quiz->generated_set_id,
            'question_id' => $version->question_id,
            'question_version_id' => $version->id,
            'position' => 1,
        ]);

        return $quiz;
    }

    private function invite(Quiz $quiz, string $name, string $code = 'K7PM-Q2XD'): QuizInvitation
    {
        return QuizInvitation::forceCreate([
            'quiz_id' => $quiz->id,
            'candidate_id' => Candidate::factory()->create(['email' => strtolower($name) . '@example.com', 'name' => $name])->id,
            'access_code_hash' => Hash::make($code),
            'email_status' => QuizInvitation::EMAIL_SENT,
            'imported_by' => $this->moderator->id,
        ]);
    }

    private function starts(string $name, string $code = 'K7PM-Q2XD'): void
    {
        $this->postJson('/api/v1/candidate/sign-in', ['email' => strtolower($name) . '@example.com', 'code' => $code], self::SPA)->assertOk();
        $this->postJson('/api/v1/candidate/attempt', [], self::SPA)->assertOk();
        $this->postJson('/api/v1/candidate/sign-out', [], self::SPA);
    }

    public function test_the_lists_split_quizzes_into_open_upcoming_and_completed_today(): void
    {
        // Midday, whatever time the tests run: every quiz is placed from there.
        $this->travelTo(now()->setTime(12, 0));
        $this->open->update(['opens_at' => now()->subMinutes(10), 'closes_at' => now()->addHours(2)]);
        $this->quiz('Meter Reader test', now()->addHours(3), now()->addHours(5));
        $this->quiz('Driver test', now()->subHours(4), now()->subHours(2)); // closed this morning
        $this->quiz('Old test', now()->subDays(3), now()->subDays(3)->addHour());

        $titles = fn (string $status) => collect($this->actingAs($this->invigilator)
            ->getJson("/api/v1/quizzes?status={$status}")->assertOk()->json('data'))->pluck('title')->all();

        $this->assertSame(['Line Technician test'], $titles('open'));
        $this->assertSame(['Meter Reader test'], $titles('scheduled'));
        $this->assertSame(['Driver test'], $titles('closed_today'));
        $this->assertSame(['Driver test', 'Old test'], $titles('closed'));
        $this->assertSame(['Driver test'], $titles('closed&closed_days=1'));

        $this->getJson('/api/v1/exam-lab')->assertOk()
            ->assertJsonPath('data.counts.open', 1)
            ->assertJsonPath('data.counts.scheduled', 1)
            ->assertJsonPath('data.counts.closed_today', 1)
            ->assertJsonPath('data.counts.closed', 2);
    }

    public function test_invigilators_filter_by_directorate_and_search(): void
    {
        $other = $this->quiz('Customer Service test', now()->subMinutes(5), now()->addHour());

        $this->actingAs($this->invigilator)
            ->getJson("/api/v1/quizzes?status=open&directorate_id={$other->directorate_id}")
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.title', 'Customer Service test');
        $this->getJson('/api/v1/quizzes?status=open&search=Line')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.title', 'Line Technician test');
    }

    public function test_the_exam_lab_lists_candidates_blocked_by_wrong_codes(): void
    {
        $esi = $this->invite($this->open, 'Esi');
        foreach (range(1, QuizInvitation::MAX_CODE_ATTEMPTS) as $try) {
            $this->postJson('/api/v1/candidate/sign-in', ['email' => 'esi@example.com', 'code' => 'WRNG-CODE'], self::SPA);
        }

        $this->actingAs($this->invigilator)->getJson('/api/v1/exam-lab')->assertOk()
            ->assertJsonPath('data.blocked.0.invitation_id', $esi->id)
            ->assertJsonPath('data.blocked.0.name', 'Esi')
            ->assertJsonPath('data.blocked.0.quiz_title', 'Line Technician test');
        $this->getJson('/api/v1/quizzes?status=open')->assertJsonPath('data.0.blocked_count', 1);
    }

    public function test_only_invigilators_have_an_exam_lab(): void
    {
        $this->actingAs($this->moderator)->getJson('/api/v1/exam-lab')->assertForbidden();
    }

    public function test_an_invigilator_adds_a_note_that_the_candidate_list_shows(): void
    {
        $ama = $this->invite($this->open, 'Ama');

        $this->actingAs($this->invigilator)
            ->postJson("/api/v1/quizzes/{$this->open->id}/candidates/{$ama->id}/notes", ['body' => ' PC froze at 10:15, moved to PC 12. '])
            ->assertCreated()
            ->assertJsonPath('data.body', 'PC froze at 10:15, moved to PC 12.');

        $this->getJson("/api/v1/quizzes/{$this->open->id}/candidates")->assertOk()
            ->assertJsonPath('data.0.notes.0.body', 'PC froze at 10:15, moved to PC 12.')
            ->assertJsonPath('data.0.notes.0.author', $this->invigilator->name);
        $this->assertDatabaseHas('audit_logs', ['action' => 'quiz.note_added']);
    }

    public function test_notes_are_for_invigilators_and_need_words(): void
    {
        $ama = $this->invite($this->open, 'Ama');
        $url = "/api/v1/quizzes/{$this->open->id}/candidates/{$ama->id}/notes";

        $this->actingAs($this->moderator)->postJson($url, ['body' => 'Hello'])->assertForbidden();
        $this->actingAs($this->invigilator)->postJson($url, ['body' => ''])->assertUnprocessable();
        $this->postJson($url, ['body' => str_repeat('a', 501)])->assertUnprocessable();
    }

    public function test_attendance_is_present_once_a_candidate_starts(): void
    {
        $this->invite($this->open, 'Ama', 'K7PM-Q2XD');
        $this->invite($this->open, 'Kofi', 'Q2XD-K7PM');
        $this->starts('Ama');

        $this->actingAs($this->invigilator)->getJson("/api/v1/quizzes/{$this->open->id}/attendance")->assertOk()
            ->assertJsonPath('data.summary', ['invited' => 2, 'present' => 1, 'absent' => 1])
            ->assertJsonPath('data.candidates.0.name', 'Ama')
            ->assertJsonPath('data.candidates.0.present', true)
            ->assertJsonPath('data.candidates.1.present', false);

        $this->get("/api/v1/quizzes/{$this->open->id}/attendance/export")->assertOk()
            ->assertHeader('Content-Disposition', 'attachment; filename="line-technician-test-attendance.xlsx"');
        $this->assertDatabaseHas('audit_logs', ['action' => 'quiz.attendance_exported']);
    }

    public function test_the_session_report_adds_up_attendance_results_actions_and_notes(): void
    {
        $ama = $this->invite($this->open, 'Ama', 'K7PM-Q2XD');
        $this->invite($this->open, 'Kofi', 'Q2XD-K7PM');
        $this->starts('Ama');

        $this->actingAs($this->invigilator);
        $base = "/api/v1/quizzes/{$this->open->id}";
        $this->postJson("{$base}/candidates/{$ama->id}/extra-time", ['minutes' => 5])->assertOk();
        $this->postJson("{$base}/candidates/{$ama->id}/notes", ['body' => 'PC froze, moved to PC 12.'])->assertCreated();
        $this->postJson("{$base}/extend", ['minutes' => 15])->assertOk();

        $this->getJson("{$base}/report")->assertOk()
            ->assertJsonPath('data.quiz.title', 'Line Technician test')
            ->assertJsonPath('data.attendance', ['invited' => 2, 'present' => 1, 'absent' => 1])
            ->assertJsonPath('data.actions.extra_time_candidates', 1)
            ->assertJsonPath('data.actions.extra_time_minutes', 5)
            ->assertJsonPath('data.actions.extended_minutes', 15)
            ->assertJsonPath('data.notes.0.candidate', 'Ama')
            ->assertJsonPath('data.notes.0.body', 'PC froze, moved to PC 12.')
            ->assertJsonPath('data.invigilators', [$this->invigilator->name]);
    }

    public function test_moderators_only_see_reports_for_their_own_directorate(): void
    {
        $other = $this->quiz('Customer Service test', now()->subMinutes(5), now()->addHour());

        $this->actingAs($this->moderator)->getJson("/api/v1/quizzes/{$this->open->id}/report")->assertOk();
        $this->getJson("/api/v1/quizzes/{$other->id}/report")->assertForbidden();
        $this->getJson("/api/v1/quizzes/{$other->id}/attendance")->assertForbidden();
    }

    public function test_in_the_lab_everyone_is_listed_sitting_first_then_not_started_then_handed_in(): void
    {
        $this->invite($this->open, 'Zara', 'AAAA-1111');   // sits, hands in
        $this->invite($this->open, 'Ama', 'BBBB-2222');    // never starts (lost her code)
        $this->invite($this->open, 'Kofi', 'CCCC-3333');   // sits, more time left
        $this->invite($this->open, 'Yaw', 'DDDD-4444');    // sits, least time left
        $this->starts('Zara', 'AAAA-1111');
        $this->postJson('/api/v1/candidate/sign-in', ['email' => 'zara@example.com', 'code' => 'AAAA-1111'], self::SPA);
        $this->postJson('/api/v1/candidate/attempt/submit', [], self::SPA)->assertOk();
        $this->postJson('/api/v1/candidate/sign-out', [], self::SPA);
        $this->starts('Yaw', 'DDDD-4444');
        $this->travel(5)->minutes();
        $this->starts('Kofi', 'CCCC-3333');

        $names = collect($this->actingAs($this->invigilator)
            ->getJson("/api/v1/quizzes/{$this->open->id}/candidates?sort=time_left")->assertOk()->json('data'))
            ->pluck('candidate.name')->all();

        $this->assertSame(['Yaw', 'Kofi', 'Ama', 'Zara'], $names);
        $this->getJson("/api/v1/quizzes/{$this->open->id}/candidates?sort=time_left&search=Ama")
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.started', false);
    }
}
