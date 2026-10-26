<?php

namespace App\Http\Controllers\Api;

use App\Enums\QuestionType;
use App\Http\Controllers\Controller;
use App\Models\AttemptQuestion;
use App\Models\QuizAttempt;
use App\Models\QuizInvitation;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * A signed-in candidate taking their quiz.
 *
 *   start:  creates the attempt (once): the deadline is now + the time
 *           allowed, and every question of the quiz's set is copied in, in
 *           the set's order (the same for everyone). Starting again resumes.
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

    public function start(Request $request): JsonResponse
    {
        $invitation = $this->invitation($request)->load(['quiz.questionSet.setQuestions', 'attempt']);

        if ($invitation->attempt === null) {
            $quiz = $invitation->quiz;
            if ($quiz->status() !== 'open') {
                return $this->error(
                    $quiz->status() === 'scheduled' ? 'This quiz has not opened yet.' : 'This quiz has closed, so it can no longer be started.',
                    [],
                    422,
                );
            }

            $setQuestions = $quiz->questionSet?->setQuestions->sortBy('position')->values() ?? collect();
            if ($setQuestions->isEmpty()) {
                return $this->error('This quiz has no questions yet. Tell the exam moderator.', [], 422);
            }

            try {
                DB::transaction(function () use ($invitation, $quiz, $setQuestions) {
                    $now = now();
                    $attempt = QuizAttempt::create([
                        'quiz_invitation_id' => $invitation->id,
                        'started_at' => $now,
                        'deadline_at' => $now->copy()->addMinutes($quiz->duration_minutes),
                        'last_seen_at' => $now,
                    ]);

                    AttemptQuestion::insert($setQuestions->map(fn ($setQuestion, $i) => [
                        'quiz_attempt_id' => $attempt->id,
                        'question_version_id' => $setQuestion->question_version_id,
                        'position' => $i + 1,
                        'change_number' => 0,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ])->all());
                });
            } catch (UniqueConstraintViolationException) {
                // Started at the same moment from another tab: use that attempt.
            }
        }

        return $this->show($request);
    }

    public function show(Request $request): JsonResponse
    {
        $attempt = $this->invitation($request)->attempt()->with(['questions.questionVersion', 'invitation.quiz'])->first();

        if ($attempt === null) {
            return response()->json(['success' => false, 'message' => 'The quiz has not been started.', 'code' => 'not_started', 'errors' => []], 404);
        }

        $attempt->forceFill(['last_seen_at' => now()])->save();

        return $this->success($this->present($attempt));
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
        if (now()->gt($attempt->deadline_at->copy()->addSeconds(self::GRACE_SECONDS))) {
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
