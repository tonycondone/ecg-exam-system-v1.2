<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AttemptQuestion;
use App\Models\Quiz;
use App\Models\QuizInvitation;
use App\Models\QuizInvitationNote;
use App\Services\AuditLogService;
use App\Support\AccessCode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * What an invigilator can do while a quiz is running (QuizPolicy::invigilate):
 *
 *   extraTime  more minutes for one candidate who is sitting it (a frozen PC)
 *   extraTimeForAll  the same for everyone sitting it now (a power cut in
 *              the hall, a late start)
 *   reopen     undo a submission (wrong button, power cut): the mark is
 *              cleared and the candidate continues with their saved answers
 *   showCode   a new access code shown on screen, to read out when the email
 *              didn't arrive or the candidate was blocked by wrong codes
 *   extend     move the quiz's closing time later
 *   addNote    a note about one candidate, for the session report
 *
 * Each is recorded in the audit log.
 */
class QuizTestDayController extends Controller
{
    public const MAX_MINUTES = 240;

    public function extraTime(Request $request, Quiz $quiz, QuizInvitation $invitation): JsonResponse
    {
        $this->authorize('invigilate', $quiz);
        $minutes = $this->minutes($request);

        $attempt = $invitation->attempt;
        if ($attempt === null) {
            return $this->error("{$invitation->candidate->name} hasn't started, so there is no time to add to yet.", [], 422);
        }
        if ($attempt->submitted_at !== null) {
            return $this->error("{$invitation->candidate->name} has already submitted. Reopen the quiz for them instead.", [], 422);
        }

        // If their time has just run out (not yet submitted), count from now.
        $from = $attempt->deadline_at->isPast() ? now() : $attempt->deadline_at;
        $old = ['deadline_at' => $attempt->deadline_at, 'extra_minutes' => $attempt->extra_minutes];
        $attempt->forceFill([
            'deadline_at' => $from->copy()->addMinutes($minutes),
            'extra_minutes' => $attempt->extra_minutes + $minutes,
        ])->save();

        AuditLogService::log($request->user(), 'quiz.extra_time', $quiz, $old, [
            'title' => $quiz->title,
            'candidate' => $invitation->candidate->email,
            'minutes' => $minutes,
            'deadline_at' => $attempt->deadline_at,
        ]);

        return $this->success(null, "{$invitation->candidate->name} has {$minutes} more minutes.");
    }

    /**
     * More minutes for every candidate sitting the quiz right now (started,
     * not submitted), each counted like extraTime. Candidates who haven't
     * started still get the full time allowed when they do.
     */
    public function extraTimeForAll(Request $request, Quiz $quiz): JsonResponse
    {
        $this->authorize('invigilate', $quiz);
        $minutes = $this->minutes($request);

        $count = DB::transaction(function () use ($quiz, $minutes) {
            $attempts = $quiz->attempts()->whereNull('submitted_at')->lockForUpdate()->get();
            foreach ($attempts as $attempt) {
                $from = $attempt->deadline_at->isPast() ? now() : $attempt->deadline_at;
                $attempt->forceFill([
                    'deadline_at' => $from->copy()->addMinutes($minutes),
                    'extra_minutes' => $attempt->extra_minutes + $minutes,
                ])->save();
            }

            return $attempts->count();
        });

        if ($count === 0) {
            return $this->error('Nobody is sitting this quiz right now, so there is no one to give time to.', [], 422);
        }

        AuditLogService::log($request->user(), 'quiz.extra_time_all', $quiz, null, [
            'title' => $quiz->title,
            'candidates' => $count,
            'minutes' => $minutes,
        ]);

        $who = $count === 1 ? '1 candidate has' : "{$count} candidates have";

        return $this->success(['candidates' => $count], "{$who} {$minutes} more minutes.");
    }

    public function reopen(Request $request, Quiz $quiz, QuizInvitation $invitation): JsonResponse
    {
        $this->authorize('invigilate', $quiz);
        $minutes = $this->minutes($request);

        $attempt = $invitation->attempt;
        if ($attempt?->submitted_at === null) {
            return $this->error("{$invitation->candidate->name} hasn't submitted, so there is nothing to reopen.", [], 422);
        }

        $old = $attempt->only(['submitted_at', 'submitted_via', 'score', 'max_score', 'percent', 'passed', 'deadline_at']);
        DB::transaction(function () use ($attempt, $minutes, $request) {
            $attempt->forceFill([
                'submitted_at' => null,
                'submitted_via' => null,
                'score' => null,
                'max_score' => null,
                'percent' => null,
                'passed' => null,
                'deadline_at' => now()->addMinutes($minutes),
                'extra_minutes' => $attempt->extra_minutes + $minutes,
                'reopened_by' => $request->user()->id,
            ])->save();
            AttemptQuestion::where('quiz_attempt_id', $attempt->id)->update(['is_correct' => null]);
        });

        AuditLogService::log($request->user(), 'quiz.attempt_reopened', $quiz, $old, [
            'title' => $quiz->title,
            'candidate' => $invitation->candidate->email,
            'minutes' => $minutes,
        ]);

        return $this->success(null, "{$invitation->candidate->name} can carry on for {$minutes} minutes. Their answers so far are kept.");
    }

    /**
     * A new code for the moderator to read out. Shown once; the old code
     * (and any wrong-code block) is gone.
     */
    public function showCode(Request $request, Quiz $quiz, QuizInvitation $invitation): JsonResponse
    {
        $this->authorize('invigilate', $quiz);

        if ($invitation->attempt?->submitted_at !== null) {
            return $this->error("{$invitation->candidate->name} has already submitted.", [], 422);
        }

        $code = AccessCode::generate();
        $invitation->forceFill([
            'access_code_hash' => Hash::make($code),
            // A new code starts with a clean slate of wrong tries.
            'failed_code_attempts' => 0,
            'blocked_until' => null,
        ])->save();

        AuditLogService::log($request->user(), 'quiz.code_shown', $quiz, null, [
            'title' => $quiz->title,
            'candidate' => $invitation->candidate->email,
        ]);

        return $this->success(['code' => $code], "New code for {$invitation->candidate->name}. Their old code no longer works.");
    }

    /**
     * Close the quiz later. Starting is allowed again until the new time.
     */
    public function extend(Request $request, Quiz $quiz): JsonResponse
    {
        $this->authorize('invigilate', $quiz);
        $minutes = $this->minutes($request);

        $old = $quiz->closes_at;
        // A quiz that has already closed is extended from now.
        $quiz->forceFill(['closes_at' => ($old->isPast() ? now() : $old)->copy()->addMinutes($minutes)])->save();

        AuditLogService::log($request->user(), 'quiz.extended', $quiz, ['closes_at' => $old], [
            'title' => $quiz->title,
            'closes_at' => $quiz->closes_at,
            'minutes' => $minutes,
        ]);

        return $this->success(['closes_at' => $quiz->closes_at], 'The quiz now closes at ' . $quiz->closes_at->format('H:i') . '.');
    }

    /**
     * A note about one candidate ("PC froze at 10:15, moved to PC 12"), for
     * the session report. Candidates never see notes.
     */
    public function addNote(Request $request, Quiz $quiz, QuizInvitation $invitation): JsonResponse
    {
        $this->authorize('invigilate', $quiz);
        $body = trim((string) $request->validate([
            'body' => ['required', 'string', 'max:' . QuizInvitationNote::MAX_LENGTH],
        ], [
            'body.required' => 'Write the note first.',
            'body.max' => 'Keep the note to ' . QuizInvitationNote::MAX_LENGTH . ' characters.',
        ])['body']);

        $note = $invitation->notes()->create(['user_id' => $request->user()->id, 'body' => $body]);

        AuditLogService::log($request->user(), 'quiz.note_added', $quiz, null, [
            'title' => $quiz->title,
            'candidate' => $invitation->candidate->email,
            'note' => $body,
        ]);

        return $this->success([
            'id' => $note->id,
            'body' => $note->body,
            'author' => $request->user()->name,
            'created_at' => $note->created_at,
        ], "Note saved for {$invitation->candidate->name}.", 201);
    }

    private function minutes(Request $request): int
    {
        return (int) $request->validate([
            'minutes' => ['required', 'integer', 'min:1', 'max:' . self::MAX_MINUTES],
        ], [
            'minutes.max' => 'At most ' . self::MAX_MINUTES . ' minutes at a time.',
        ])['minutes'];
    }
}
