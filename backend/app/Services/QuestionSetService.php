<?php

namespace App\Services;

use App\Enums\QuestionStatus;
use App\Models\GeneratedSet;
use App\Models\GeneratedSetQuestion;
use App\Models\JobRole;
use App\Models\Question;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Draws a random set of approved questions from the bank for one job role
 * (optionally one subject), with a chosen number of each difficulty - e.g.
 * 30 easy, 15 medium, 5 hard. Superadmins use this to pull questions for a
 * paper or a practice set.
 *
 * Questions are picked at random within each difficulty, and the set runs
 * easy first, then medium, then hard. Each set freezes the question version
 * that was current when it was drawn, so later edits never change an existing
 * set. Selected rows are locked for the transaction so two simultaneous draws
 * see a consistent pool.
 */
class QuestionSetService
{
    public const DIFFICULTIES = ['easy', 'medium', 'hard'];

    public const MAX_QUESTIONS = 200;

    /**
     * How many approved questions of each difficulty can be drawn.
     *
     * @return array{easy: int, medium: int, hard: int}
     */
    public function available(JobRole $jobRole, ?int $subjectId = null): array
    {
        $counts = DB::table('questions')
            ->join('question_versions', 'question_versions.id', '=', 'questions.current_version_id')
            ->where('questions.status', QuestionStatus::Approved->value)
            ->where('questions.job_role_id', $jobRole->id)
            ->when($subjectId, fn ($q) => $q->where('questions.subject_id', $subjectId))
            ->groupBy('question_versions.difficulty')
            ->selectRaw('question_versions.difficulty as difficulty, count(*) as total')
            ->pluck('total', 'difficulty');

        return array_combine(
            self::DIFFICULTIES,
            array_map(fn ($level) => (int) ($counts[$level] ?? 0), self::DIFFICULTIES),
        );
    }

    /**
     * @param array{easy?: int, medium?: int, hard?: int} $counts
     */
    public function generate(JobRole $jobRole, array $counts, User $generator, ?int $subjectId = null): GeneratedSet
    {
        $wanted = array_filter(
            array_map('intval', array_intersect_key($counts, array_flip(self::DIFFICULTIES))),
            fn ($n) => $n > 0,
        );

        $this->ensureEnough($jobRole, $wanted, $subjectId);

        return DB::transaction(function () use ($jobRole, $wanted, $subjectId, $generator) {
            // Random within each difficulty; easy first, then medium, then hard.
            $questions = collect(self::DIFFICULTIES)
                ->filter(fn ($level) => isset($wanted[$level]))
                ->flatMap(fn ($level) => $this->pool($jobRole, $subjectId, $level)
                    ->inRandomOrder()
                    ->lockForUpdate()
                    ->limit($wanted[$level])
                    ->get());

            $set = GeneratedSet::create([
                'directorate_id' => $jobRole->directorate_id,
                'job_role_id' => $jobRole->id,
                'generated_by' => $generator->id,
                'question_count' => $questions->count(),
                'generated_at' => now(),
            ]);

            $position = 1;
            foreach ($questions as $question) {
                GeneratedSetQuestion::create([
                    'generated_set_id' => $set->id,
                    'question_id' => $question->id,
                    'question_version_id' => $question->current_version_id,
                    'position' => $position++,
                ]);
            }

            AuditLogService::log($generator, 'question_set.generated', $set, null, [
                ...$set->toArrayWithDefaults(),
                'counts' => $wanted,
                'subject_id' => $subjectId,
            ]);

            return $set->fresh(['setQuestions']);
        });
    }

    /**
     * Approved questions of one difficulty, by the difficulty of their current version.
     */
    public function pool(JobRole $jobRole, ?int $subjectId, string $difficulty): Builder
    {
        return Question::where('status', QuestionStatus::Approved)
            ->where('job_role_id', $jobRole->id)
            ->when($subjectId, fn ($q) => $q->where('subject_id', $subjectId))
            ->whereHas('currentVersion', fn ($v) => $v->where('difficulty', $difficulty));
    }

    /**
     * Refuse, naming every difficulty that's short, before anything is drawn.
     */
    public function ensureEnough(JobRole $jobRole, array $wanted, ?int $subjectId): void
    {
        $available = $this->available($jobRole, $subjectId);

        $short = [];
        foreach ($wanted as $level => $n) {
            if ($available[$level] < $n) {
                $short[] = "{$n} {$level} (only {$available[$level]} approved)";
            }
        }

        if ($short !== []) {
            throw new RuntimeException(
                "Not enough approved questions for {$jobRole->name}" . ($subjectId ? ' in this subject' : '')
                . ': you asked for ' . implode(', ', $short) . '.',
            );
        }
    }
}
