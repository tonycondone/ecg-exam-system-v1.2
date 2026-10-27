<?php

namespace App\Http\Controllers\Api;

use App\Enums\QuestionType;
use App\Http\Controllers\Controller;
use App\Models\AttemptQuestion;
use App\Models\QuizAttempt;
use App\Models\QuizInvitation;
use App\Services\QuizMarker;
use App\Services\QuizPaper;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * A signed-in candidate taking their quiz.
 *
 *   start:  creates the attempt (once): the deadline is now + the time
 *           allowed, and the candidate's paper is copied in (QuizPaper: the
 *           quiz's set, or a paper drawn just for them). Starting again resumes.
 *   show:   the questions (never the answers) with what the candidate chose,
 *           the deadline and the server's clock, so a reloaded or different
 *           computer carries on where the candidate left off.
 *   answer: saves one answer as it is chosen. The browser numbers its saves
 *           per question, and an older save arriving late never overwrites a
 *           newer one. Saves stop at the deadline (plus a short grace period
 *           for answers already on their way).
 */
class CandidateAttemptController extends Controller
{
    /** Seconds after the deadline that saves sent just before it still count. */
    public const GRACE_SECONDS = 30;

    public function __construct(
        private QuizMarker $marker,
        private QuizPaper $paper,
    ) {}

    public function start(Request $request): JsonResponse
    {
        $invitation = $this->invitation($request)->load(['quiz.questionSet', 'quiz.jobRole', 'attempt']);

        if ($invitation->attempt === null) {
            $quiz = $invitation->quiz;
            if ($quiz->status() !== 'open') {
                return $this->error(
                    $quiz->status() === 'scheduled' ? 'This quiz has not opened yet.' : 'This quiz has closed, so it can no longer be started.',
                    [],
                    422,
                );
            }

            try {
                DB::transaction(function () use ($invitation, $quiz) {
                    // Drawn inside the transaction so the least-used counts include
                    // every paper already saved.
                    $versionIds = $this->paper->draw($quiz);
                    if ($versionIds === []) {
                        throw new RuntimeException('This quiz has no questions yet. Tell the exam moderator.');
                    }

                    $now = now();
                    $attempt = QuizAttempt::create([
                        'quiz_invitation_id' => $invitation->id,
                        'started_at' => $now,
                        'deadline_at' => $now->copy()->addMinutes($quiz->duration_minutes),
                        'last_seen_at' => $now,
                    ]);

                    AttemptQuestion::insert(array_map(fn ($versionId, $i) => [
                        'quiz_attempt_id' => $attempt->id,
                        'question_version_id' => $versionId,
                        'position' => $i + 1,
                        'change_number' => 0,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ], $versionIds, array_keys($versionIds)));
                });
            } catch (UniqueConstraintViolationException) {
                // Started at the same moment from another tab: use that attempt.
            } catch (RuntimeException $e) {
                return $this->error($e->getMessage(), [], 422);
            }
        }

        return $this->show($request);
    }

    public function show(Request $request): JsonResponse
    {
        // A fresh read: start() may have just created it.
        $attempt = $this->invitation($request)->attempt()->first();

        if ($attempt === null) {
            return response()->json(['success' => false, 'message' => 'The quiz has not been started.', 'code' => 'not_started', 'errors' => []], 404);
        }

        // Came back after the time ran out (and the scheduled job hasn't run yet).
        $this->marker->submitIfExpired($attempt);

        $attempt = $attempt->fresh(['questions.questionVersion', 'invitation.quiz']);
        $attempt->forceFill(['last_seen_at' => now()])->save();

        return $this->success($this->present($attempt));
    }

    /**
     * The deadline as it stands now (a moderator may have added time) and
     * the server's clock. The quiz page asks every half minute.
     */
    public function clock(Request $request): JsonResponse
    {
        $attempt = $this->invitation($request)->attempt()->first();
        if ($attempt === null) {
            return response()->json(['success' => false, 'message' => 'The quiz has not been started.', 'code' => 'not_started', 'errors' => []], 404);
        }
        $attempt->forceFill(['last_seen_at' => now()])->save();

        return $this->success([
            'deadline_at' => $attempt->deadline_at,
            'submitted_at' => $attempt->submitted_at,
            'server_now' => now(),
        ]);
    }

    /**
     * Hand in the quiz: it is marked at once and answers can no longer
     * change. Submitting twice (two tabs) returns the same result.
     */
    public function submit(Request $request): JsonResponse
    {
        $attempt = $this->invitation($request)->attempt;
        if ($attempt === null) {
            return response()->json(['success' => false, 'message' => 'The quiz has not been started.', 'code' => 'not_started', 'errors' => []], 404);
        }

        if ($attempt->submitted_at === null) {
            $this->marker->submit(
                $attempt,
                // After the deadline it is the time running out (the page hands in by itself).
                now()->gt($attempt->deadline_at) ? QuizMarker::VIA_TIME_UP : QuizMarker::VIA_CANDIDATE,
            );
        }

        return $this->success(self::result($attempt->fresh()), 'Your quiz has been submitted.');
    }

    /**
     * After submitting: each question with the candidate's answer, the
     * correct answer and the explanation (shown on screen only).
     */
    public function review(Request $request): JsonResponse
    {
        $attempt = $this->invitation($request)->attempt()->with(['questions.questionVersion', 'invitation.quiz'])->first();
        if ($attempt === null || $attempt->submitted_at === null) {
            return response()->json(['success' => false, 'message' => 'The answers can be reviewed once the quiz has been submitted.', 'code' => 'not_submitted', 'errors' => []], 403);
        }

        return $this->success([
            'result' => self::result($attempt),
            'questions' => $attempt->questions->map(fn (AttemptQuestion $q) => [
                'position' => $q->position,
                'question_text' => $q->questionVersion->question_text,
                'question_type' => $q->questionVersion->question_type->value,
                'options' => self::options($q),
                'answer' => $q->chosen_answer,
                'correct_answer' => $q->questionVersion->correct_answer,
                'is_correct' => (bool) $q->is_correct,
                'explanation' => $q->questionVersion->explanation,
            ])->values(),
        ]);
    }

    /**
     * The candidate's result, shown once they have submitted.
     *
     * @return array{submitted_at: mixed, score: int|null, max_score: int|null, percent: float|null, passed: bool|null, pass_mark_percent: int}|null
     */
    public static function result(QuizAttempt $attempt): ?array
    {
        if ($attempt->submitted_at === null) {
            return null;
        }

        return [
            'submitted_at' => $attempt->submitted_at,
            'score' => $attempt->score,
            'max_score' => $attempt->max_score,
            'percent' => $attempt->percent === null ? null : (float) $attempt->percent,
            'passed' => $attempt->passed,
            'pass_mark_percent' => $attempt->invitation->quiz->pass_mark_percent,
        ];
    }

    public function answer(Request $request, int $position): JsonResponse
    {
        $data = $request->validate([
            'answer' => ['present', 'nullable', 'string', 'max:20'],
            'change_number' => ['required', 'integer', 'min:1'],
        ]);

        $attempt = $this->invitation($request)->attempt;
        if ($attempt === null) {
            return response()->json(['success' => false, 'message' => 'The quiz has not been started.', 'code' => 'not_started', 'errors' => []], 404);
        }
        if ($attempt->submitted_at !== null) {
            return response()->json(['success' => false, 'message' => 'This quiz has been submitted, so answers can no longer change.', 'code' => 'submitted', 'errors' => []], 422);
        }
        if ($this->marker->submitIfExpired($attempt)) {
            return response()->json(['success' => false, 'message' => 'Time is up, so answers can no longer change.', 'code' => 'time_up', 'errors' => []], 422);
        }

        $question = $attempt->questions()->where('position', $position)->with('questionVersion')->first();
        if ($question === null) {
            return $this->error('There is no such question.', [], 404);
        }

        $answer = $data['answer'];
        if ($answer !== null && ! in_array($answer, array_column(self::options($question), 'key'), true)) {
            return $this->error('That is not one of the answers for this question.', [], 422);
        }

        // Only a newer save counts; an older one arriving late is ignored.
        $saved = AttemptQuestion::whereKey($question->id)
            ->where('change_number', '<', $data['change_number'])
            ->update([
                'chosen_answer' => $answer,
                'answered_at' => $answer === null ? null : now(),
                'change_number' => $data['change_number'],
                'updated_at' => now(),
            ]);

        $attempt->forceFill(['last_seen_at' => now()])->save();
        $question->refresh();

        return $this->success([
            'position' => $question->position,
            'answer' => $question->chosen_answer,
            'change_number' => $question->change_number,
            'ignored' => $saved === 0,
        ]);
    }

    private function invitation(Request $request): QuizInvitation
    {
        return $request->attributes->get('quiz_invitation');
    }

    /**
     * The answer choices: the question's options, or True / False.
     *
     * @return list<array{key: string, text: string}>
     */
    private static function options(AttemptQuestion $question): array
    {
        $version = $question->questionVersion;

        return $version->question_type === QuestionType::TrueFalse
            ? [['key' => 'true', 'text' => 'True'], ['key' => 'false', 'text' => 'False']]
            : array_values(array_map(fn ($o) => ['key' => (string) $o['key'], 'text' => (string) $o['text']], $version->options ?? []));
    }

    private function present(QuizAttempt $attempt): array
    {
        $quiz = $attempt->invitation->quiz;

        return [
            'quiz' => ['title' => $quiz->title, 'duration_minutes' => $quiz->duration_minutes],
            'attempt' => [
                'started_at' => $attempt->started_at,
                'deadline_at' => $attempt->deadline_at,
                'submitted_at' => $attempt->submitted_at,
                // The browser's clock may be wrong; the countdown uses this offset.
                'server_now' => now(),
            ],
            'result' => self::result($attempt),
            // Never the correct answer or explanation.
            'questions' => $attempt->questions->map(fn (AttemptQuestion $q) => [
                'position' => $q->position,
                'question_text' => $q->questionVersion->question_text,
                'question_type' => $q->questionVersion->question_type->value,
                'options' => self::options($q),
                'answer' => $q->chosen_answer,
                'change_number' => $q->change_number,
            ])->values(),
        ];
    }
}
