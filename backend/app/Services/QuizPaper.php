<?php

namespace App\Services;

use App\Models\Quiz;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * The questions one candidate gets when they start, as question version ids
 * in the order shown.
 *
 *   Same paper (question set):  the set's questions, in the set's order.
 *   Different paper per candidate: for each difficulty, the approved
 *     questions used least so far in this quiz are taken first (random among
 *     equals), so every question appears about equally often and nobody gets
 *     a paper made only of the questions everyone else had; then the whole
 *     paper is shuffled.
 */
class QuizPaper
{
    public function __construct(private QuestionSetService $bank) {}

    /**
     * @throws RuntimeException when the bank no longer has enough approved questions
     *
     * @return list<int> question version ids, in order
     */
    public function draw(Quiz $quiz): array
    {
        if (! $quiz->isRandom()) {
            return $quiz->questionSet?->setQuestions()->orderBy('position')->pluck('question_version_id')->all() ?? [];
        }

        $wanted = array_filter(array_map('intval', $quiz->draw_counts ?? []), fn ($n) => $n > 0);

        try {
            $this->bank->ensureEnough($quiz->jobRole, $wanted, $quiz->subject_id);
        } catch (RuntimeException) {
            throw new RuntimeException('This quiz needs more approved questions than the bank now has. Tell the exam moderator.');
        }

        $used = $this->timesUsed($quiz);
        $paper = collect();
        foreach ($wanted as $difficulty => $count) {
            $paper = $paper->merge(
                $this->bank->pool($quiz->jobRole, $quiz->subject_id, $difficulty)
                    ->get(['id', 'current_version_id'])
                    ->shuffle()                                     // random among equals...
                    ->sortBy(fn ($question) => $used[$question->id] ?? 0) // ...least used first (stable sort)
                    ->take($count)
                    ->pluck('current_version_id'),
            );
        }

        return $paper->shuffle()->values()->all();
    }

    /**
     * How many papers in this quiz each question has been on so far.
     *
     * @return array<int, int> question id => times used
     */
    private function timesUsed(Quiz $quiz): array
    {
        return DB::table('attempt_questions')
            ->join('quiz_attempts', 'quiz_attempts.id', '=', 'attempt_questions.quiz_attempt_id')
            ->join('quiz_invitations', 'quiz_invitations.id', '=', 'quiz_attempts.quiz_invitation_id')
            ->join('question_versions', 'question_versions.id', '=', 'attempt_questions.question_version_id')
            ->where('quiz_invitations.quiz_id', $quiz->id)
            ->groupBy('question_versions.question_id')
            ->selectRaw('question_versions.question_id as question_id, count(*) as times')
            ->pluck('times', 'question_id')
            ->map(fn ($n) => (int) $n)
            ->all();
    }
}
