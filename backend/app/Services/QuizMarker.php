<?php

namespace App\Services;

use App\Http\Controllers\Api\CandidateAttemptController;
use App\Models\AttemptQuestion;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Submits and marks an attempt: one mark per question answered correctly,
 * against the question version frozen when the attempt started. The result
 * (score, max_score, percent, passed) is stored once and never recalculated.
 */
class QuizMarker
{
    /** The candidate pressed Submit. */
    public const VIA_CANDIDATE = 'candidate';

    /** The time ran out (the open page, the scheduled job, or a late visit). */
    public const VIA_TIME_UP = 'time_up';

    public function submit(QuizAttempt $attempt, string $via): QuizAttempt
    {
        return DB::transaction(function () use ($attempt, $via) {
            /** @var QuizAttempt $fresh */
            $fresh = QuizAttempt::whereKey($attempt->id)->lockForUpdate()->firstOrFail();
            if ($fresh->submitted_at !== null) {
                return $fresh; // already submitted (another tab, or the job got there first)
            }

            $questions = $fresh->questions()->with('questionVersion')->get();
            $score = 0;
            foreach ($questions as $question) {
                $correct = $question->chosen_answer !== null
                    && (string) $question->chosen_answer === (string) $question->questionVersion->correct_answer;
                $score += $correct ? 1 : 0;
                AttemptQuestion::whereKey($question->id)->update(['is_correct' => $correct]);
            }

            $max = $questions->count();
            $percent = $max === 0 ? 0 : round($score / $max * 100, 2);
            $passMark = $fresh->invitation()->with('quiz')->first()->quiz->pass_mark_percent;

            $fresh->forceFill([
                // Time ran out: it counts as submitted at the deadline, not when noticed.
                'submitted_at' => $via === self::VIA_TIME_UP ? $fresh->deadline_at->copy()->min(now()) : now(),
                'submitted_via' => $via,
                'score' => $score,
                'max_score' => $max,
                'percent' => $percent,
                'passed' => $percent >= $passMark,
            ])->save();

            return $fresh;
        });
    }

    /**
     * Submit an attempt whose time (plus the grace for saves on their way)
     * has run out. Returns whether it did.
     */
    public function submitIfExpired(QuizAttempt $attempt): bool
    {
        if ($attempt->submitted_at !== null || now()->lte(self::closesAt($attempt))) {
            return false;
        }
        $this->submit($attempt, self::VIA_TIME_UP);

        return true;
    }

    /**
     * Submit every attempt whose time has run out. For the scheduled job.
     *
     * Uses the deadline_at directly (without the grace period subtraction) because
     * submitIfExpired() handles the grace period internally via its own check.
     * The grace period (CandidateAttemptController::GRACE_SECONDS = 30) is intended
     * for candidate-side answer saves, not for the scheduled job.
     */
    public function submitAllExpired(): int
    {
        $count = 0;
        QuizAttempt::whereNull('submitted_at')
            ->where('deadline_at', '<', now())
            ->orderBy('id')
            ->each(function (QuizAttempt $attempt) use (&$count) {
                $count += $this->submitIfExpired($attempt) ? 1 : 0;
            });

        return $count;
    }

    /**
     * Submit one quiz's attempts whose time has run out, so its results are
     * complete even if the scheduler isn't running.
     */
    public function submitExpiredFor(Quiz $quiz): int
    {
        $count = 0;
        QuizAttempt::whereNull('submitted_at')
            ->where('deadline_at', '<', now()->subSeconds(CandidateAttemptController::GRACE_SECONDS))
            ->whereHas('invitation', fn ($q) => $q->where('quiz_id', $quiz->id))
            ->each(function (QuizAttempt $attempt) use (&$count) {
                $count += $this->submitIfExpired($attempt) ? 1 : 0;
            });

        return $count;
    }

    /**
     * When answers stop being accepted.
     */
    public static function closesAt(QuizAttempt $attempt): Carbon
    {
        return $attempt->deadline_at->copy()->addSeconds(CandidateAttemptController::GRACE_SECONDS);
    }
}
