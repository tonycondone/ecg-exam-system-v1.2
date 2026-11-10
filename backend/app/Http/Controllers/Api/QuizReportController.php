<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Quiz;
use App\Models\QuizInvitation;
use App\Models\QuizInvitationNote;
use App\Services\AuditLogService;
use App\Services\QuizMarker;
use App\Support\Xlsx;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * After a sitting: who was present, and the session report for HR.
 *
 *   attendance        every invited candidate, Present (they started the
 *                     quiz) or Absent. Filled in by the system, nothing ticked.
 *   attendanceExport  the same as an Excel workbook
 *   report            attendance, results, what the invigilator did (from the
 *                     audit log) and their notes
 */
class QuizReportController extends Controller
{
    /** Test-day actions counted in the session report. */
    private const ACTIONS = ['quiz.extra_time', 'quiz.extra_time_all', 'quiz.code_shown', 'quiz.attempt_reopened', 'quiz.extended', 'quiz.note_added'];

    public function __construct(private readonly QuizMarker $marker) {}

    public function attendance(Request $request, Quiz $quiz): JsonResponse
    {
        $this->authorize('view', $quiz);
        $rows = $this->attendanceRows($quiz);
        $present = $rows->where('present', true)->count();

        return $this->success([
            'summary' => ['invited' => $rows->count(), 'present' => $present, 'absent' => $rows->count() - $present],
            'candidates' => $rows->values(),
        ]);
    }

    public function attendanceExport(Request $request, Quiz $quiz): Response
    {
        $this->authorize('view', $quiz);

        $rows = [['Name', 'Email', 'Phone', 'Staff ID', 'Attendance', 'Started']];
        foreach ($this->attendanceRows($quiz) as $row) {
            $rows[] = [
                $row['name'],
                $row['email'],
                (string) $row['phone'],
                (string) $row['staff_id'],
                $row['present'] ? 'Present' : 'Absent',
                $row['started_at']?->format('Y-m-d H:i') ?? '',
            ];
        }

        AuditLogService::log($request->user(), 'quiz.attendance_exported', $quiz, null, [
            'rows' => count($rows) - 1,
            'title' => $quiz->title,
        ]);

        $name = Str::slug($quiz->title) ?: 'quiz';

        return response(Xlsx::build($rows, [26, 32, 14, 12, 12, 17], 'Attendance'), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => "attachment; filename=\"{$name}-attendance.xlsx\"",
        ]);
    }

    public function report(Request $request, Quiz $quiz): JsonResponse
    {
        $this->authorize('view', $quiz);
        // Anyone whose time ran out is marked before the report is drawn up.
        $this->marker->submitExpiredFor($quiz);

        $quiz->load('directorate:id,name');
        $attendance = $this->attendanceRows($quiz);
        $present = $attendance->where('present', true)->count();
        $submitted = $quiz->attempts()->whereNotNull('submitted_at')->get(['quiz_attempts.percent', 'quiz_attempts.passed', 'quiz_attempts.submitted_via']);

        $logs = AuditLog::query()
            ->where('entity_type', 'quiz')
            ->where('entity_id', $quiz->id)
            ->whereIn('action', self::ACTIONS)
            ->with('user:id,name')
            ->get();
        $extra = $logs->where('action', 'quiz.extra_time');

        $notes = QuizInvitationNote::query()
            ->whereIn('quiz_invitation_id', $quiz->invitations()->select('id'))
            ->with(['invitation.candidate:id,name', 'author:id,name'])
            ->oldest()
            ->oldest('id')
            ->get()
            ->map(fn (QuizInvitationNote $note) => [
                'id' => $note->id,
                'candidate' => $note->invitation->candidate->name,
                'body' => $note->body,
                'author' => $note->author?->name,
                'created_at' => $note->created_at,
            ]);

        return $this->success([
            'quiz' => [
                'id' => $quiz->id,
                'title' => $quiz->title,
                'directorate' => $quiz->directorate?->name,
                'opens_at' => $quiz->opens_at,
                'closes_at' => $quiz->closes_at,
                'duration_minutes' => $quiz->duration_minutes,
                'pass_mark_percent' => $quiz->pass_mark_percent,
                'status' => $quiz->status(),
            ],
            'invigilators' => $logs->pluck('user.name')->filter()->unique()->values(),
            'attendance' => ['invited' => $attendance->count(), 'present' => $present, 'absent' => $attendance->count() - $present],
            'results' => [
                'submitted' => $submitted->count(),
                'passed' => $submitted->where('passed', true)->count(),
                'highest' => $this->percent($submitted->max('percent')),
                'average' => $this->percent($submitted->avg('percent')),
                'lowest' => $this->percent($submitted->min('percent')),
                'time_ran_out' => $submitted->where('submitted_via', QuizMarker::VIA_TIME_UP)->count(),
            ],
            'actions' => [
                'extra_time_candidates' => $extra->pluck('new_values.candidate')->unique()->count(),
                'extra_time_minutes' => (int) $extra->sum('new_values.minutes'),
                'extra_time_everyone' => $logs->where('action', 'quiz.extra_time_all')->count(),
                'codes_shown' => $logs->where('action', 'quiz.code_shown')->count(),
                'reopened' => $logs->where('action', 'quiz.attempt_reopened')->count(),
                'extended_minutes' => (int) $logs->where('action', 'quiz.extended')->sum('new_values.minutes'),
            ],
            'notes' => $notes,
        ]);
    }

    /**
     * Everyone invited, by name: Present once they have started the quiz.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function attendanceRows(Quiz $quiz): Collection
    {
        return $quiz->invitations()->with(['candidate', 'attempt:id,quiz_invitation_id,started_at'])->get()
            ->sortBy(fn (QuizInvitation $i) => mb_strtolower($i->candidate->name))
            ->map(fn (QuizInvitation $i) => [
                'id' => $i->id,
                'name' => $i->candidate->name,
                'email' => $i->candidate->email,
                'phone' => $i->candidate->phone,
                'staff_id' => $i->candidate->staff_id,
                'present' => $i->attempt !== null,
                'started_at' => $i->attempt?->started_at,
            ])
            ->values();
    }

    private function percent(mixed $value): ?float
    {
        return $value === null ? null : round((float) $value, 1);
    }
}
