<?php

namespace App\Services;

use App\Enums\QuestionStatus;
use App\Models\GeneratedSet;
use App\Models\GeneratedSetQuestion;
use App\Models\JobRole;
use App\Models\Question;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Draws a random set of approved questions from the bank for one job role
 * (optionally one subject). Superadmins use this to pull questions for a
 * paper or a practice set.
 *
 * Each set freezes the question version that was current when it was drawn,
 * so later edits to a question never change an existing set. Selected rows
 * are locked for the duration of the transaction so two simultaneous draws
 * see a consistent pool.
 */
class QuestionSetService
{
    public function generate(JobRole $jobRole, int $count, User $generator, ?int $subjectId = null): GeneratedSet
    {
        $pool = fn () => Question::where('status', QuestionStatus::Approved)
            ->where('job_role_id', $jobRole->id)
            ->when($subjectId, fn ($q) => $q->where('subject_id', $subjectId));

        $available = $pool()->count();

        if ($available < $count) {
            throw new RuntimeException(
                "Only {$available} approved " . ($available === 1 ? 'question is' : 'questions are')
                . " available for {$jobRole->name}" . ($subjectId ? ' in this subject' : '')
                . ", so a set of {$count} can't be drawn.",
            );
        }

        return DB::transaction(function () use ($pool, $jobRole, $count, $generator) {
            $questions = $pool()->inRandomOrder()->lockForUpdate()->limit($count)->get();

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

            AuditLogService::log($generator, 'question_set.generated', $set, null, $set->toArray());

            return $set->fresh(['setQuestions']);
        });
    }
}
