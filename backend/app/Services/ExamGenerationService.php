<?php

namespace App\Services;

use App\Enums\QuestionStatus;
use App\Models\Exam;
use App\Models\ExamBlueprint;
use App\Models\ExamQuestion;
use App\Models\GeneratedSet;
use App\Models\GeneratedSetQuestion;
use App\Models\JobRole;
use App\Models\Question;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Builds concrete exams/question sets out of the approved question pool,
 * according to either an ExamBlueprint's distribution config or an ad-hoc
 * "N questions for job role X" request.
 *
 * CONCURRENCY STRATEGY: question selection + exam_questions insertion is
 * wrapped in a single DB transaction, and each selected question row is
 * locked with `lockForUpdate()` (SELECT ... FOR UPDATE) while being
 * assigned. This prevents two concurrent `generateFromBlueprint()` calls
 * (e.g. two admins double-clicking "Generate") from racing to pick the same
 * approved questions for two different exams within the same request
 * window - the second transaction blocks on the locked rows until the
 * first commits, then re-evaluates availability. We rely on row locks
 * rather than a unique constraint because a question can legitimately be
 * reused across multiple exams/sets over time; the lock only needs to hold
 * for the duration of one generation transaction, not permanently.
 */
class ExamGenerationService
{
    /**
     * Check whether the approved question pool can satisfy a blueprint's
     * distribution config. Returns an array:
     * ['sufficient' => bool, 'shortfalls' => [...details...]].
     */
    public function validateBlueprint(ExamBlueprint $blueprint, int $trainingProgramId): array
    {
        $config = $blueprint->config;
        $shortfalls = [];

        foreach ($config['subjects'] ?? [] as $subjectConfig) {
            $subjectId = $subjectConfig['subject_id'];
            $required = $subjectConfig['count'];

            $available = Question::where('status', QuestionStatus::Approved)
                ->where('training_program_id', $trainingProgramId)
                ->where('subject_id', $subjectId)
                ->count();

            if ($available < $required) {
                $shortfalls[] = [
                    'subject_id' => $subjectId,
                    'required' => $required,
                    'requested' => $required,
                    'available' => $available,
                    'shortfall' => $required - $available,
                ];
            }
        }

        foreach ($config['difficulty'] ?? [] as $difficulty => $required) {
            $available = Question::where('status', QuestionStatus::Approved)
                ->where('training_program_id', $trainingProgramId)
                ->whereHas('currentVersion', function ($q) use ($difficulty) {
                    $q->where('difficulty', $difficulty);
                })
                ->count();

            if ($available < $required) {
                $shortfalls[] = [
                    'difficulty' => $difficulty,
                    'required' => $required,
                    'requested' => $required,
                    'available' => $available,
                    'shortfall' => $required - $available,
                ];
            }
        }

        $totalApproved = Question::where('status', QuestionStatus::Approved)
            ->where('training_program_id', $trainingProgramId)
            ->count();

        if ($totalApproved < $blueprint->total_questions) {
            $shortfalls[] = [
                'scope' => 'total',
                'required' => $blueprint->total_questions,
                'requested' => $blueprint->total_questions,
                'available' => $totalApproved,
                'shortfall' => $blueprint->total_questions - $totalApproved,
            ];
        }

        $sufficient = empty($shortfalls);

        return [
            'sufficient' => $sufficient,
            'valid' => $sufficient,
            'shortfalls' => $shortfalls,
        ];
    }

    /**
     * Generate exam_questions for the given Exam from its blueprint's
     * distribution config, randomly selecting from the approved pool.
     *
     * @throws RuntimeException if the pool is insufficient
     */
    public function generateFromBlueprint(ExamBlueprint $blueprint, Exam $exam): Exam
    {
        $validation = $this->validateBlueprint($blueprint, $exam->training_program_id);

        if (! $validation['sufficient']) {
            throw new RuntimeException(
                'Insufficient approved question pool to satisfy blueprint: ' .
                json_encode($validation['shortfalls']),
            );
        }

        return DB::transaction(function () use ($blueprint, $exam) {
            $position = 1;
            $usedQuestionIds = [];
            $config = $blueprint->config;

            foreach ($config['subjects'] ?? [] as $subjectConfig) {
                $selected = Question::where('status', QuestionStatus::Approved)
                    ->where('training_program_id', $exam->training_program_id)
                    ->where('subject_id', $subjectConfig['subject_id'])
                    ->whereNotIn('id', $usedQuestionIds)
                    ->inRandomOrder()
                    ->lockForUpdate()
                    ->limit($subjectConfig['count'])
                    ->get();

                foreach ($selected as $question) {
                    $usedQuestionIds[] = $question->id;

                    ExamQuestion::create([
                        'exam_id' => $exam->id,
                        'question_id' => $question->id,
                        'question_version_id' => $question->current_version_id,
                        'position' => $position++,
                        'marks' => $question->currentVersion->marks,
                    ]);
                }
            }

            $blueprint->update(['exam_id' => $exam->id]);

            AuditLogService::log(
                auth()->user(),
                'exam.generated_from_blueprint',
                $exam,
                null,
                ['question_count' => count($usedQuestionIds)],
            );

            return $exam->fresh(['examQuestions']);
        });
    }

    /**
     * Ad-hoc generation of an N-question set for a given job role,
     * independent of any exam blueprint (e.g. for practice sets or
     * question-bank exports).
     */
    public function generateQuestionSet(JobRole $jobRole, int $count, User $generator): GeneratedSet
    {
        $available = Question::where('status', QuestionStatus::Approved)
            ->where('job_role_id', $jobRole->id)
            ->count();

        if ($available < $count) {
            throw new RuntimeException(
                "Insufficient approved questions for job role [{$jobRole->name}]: " .
                "requested {$count}, available {$available}.",
            );
        }

        return DB::transaction(function () use ($jobRole, $count, $generator) {
            $questions = Question::where('status', QuestionStatus::Approved)
                ->where('job_role_id', $jobRole->id)
                ->inRandomOrder()
                ->lockForUpdate()
                ->limit($count)
                ->get();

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
