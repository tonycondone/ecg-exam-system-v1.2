<?php

namespace App\Http\Resources;

use App\Enums\AttemptResult;
use App\Enums\AttemptStatus;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ExamAttemptResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $examLoaded = $this->relationLoaded('exam');
        $exam = $examLoaded ? $this->exam : null;

        $questionsLoaded = $examLoaded && $exam?->relationLoaded('examQuestions');
        $totalMarks = $questionsLoaded ? $exam->examQuestions->sum('marks') : null;

        $passMarkPercentage = $exam?->pass_mark;
        $passed = $this->result === AttemptResult::Pass;

        return [
            'id' => $this->id,
            'exam_id' => $this->exam_id,
            'user_id' => $this->user_id,
            'started_at' => $this->started_at,
            'submitted_at' => $this->submitted_at,
            'graded_at' => $this->status === AttemptStatus::Graded ? $this->submitted_at : null,
            // Computed, not stored: duration_minutes is fixed at exam
            // creation time, so expiry is always started_at + duration.
            // The candidate's countdown timer and the server's own
            // acceptance of late submissions should both key off this.
            // Guarded with whenLoaded since not every caller eager-loads
            // the exam relation (e.g. list views of attempts).
            'expires_at' => $this->whenLoaded(
                'exam',
                fn () => $this->started_at?->copy()->addMinutes($this->exam->duration_minutes),
            ),
            'status' => $this->status->value,
            'score' => $this->score,
            'percentage' => $this->percentage,
            'result' => $this->result?->value,

            // Exam-level context + result convenience fields. Only populated
            // when the controller eager-loads the `exam` relation (e.g. the
            // result endpoint used by ExamResultsPage).
            'exam_title' => $exam?->name,
            'marks_awarded' => $this->score,
            'total_marks' => $totalMarks,
            'passed' => $passed,
            'pass_mark_percentage' => $passMarkPercentage,

            // Only populated when the controller explicitly loads
            // `exam.examQuestions.questionVersion` (i.e. when starting or
            // fetching an attempt for the candidate to take) - never
            // includes correct_answer/explanation, see
            // CandidateExamQuestionResource.
            'questions' => $questionsLoaded
                ? CandidateExamQuestionResource::collection($exam->examQuestions)
                : $this->whenLoaded('exam', fn () => null),
            'answers' => $this->whenLoaded('answers', fn () => $this->answers->map(fn ($a) => [
                'id' => $a->id,
                'question_id' => $a->question_id,
                'answer' => $a->answer,
                // While the attempt is still open, grading feedback would
                // let a candidate read back which answers are correct
                // (probe an option, check is_correct, repeat). Only expose
                // it once the attempt can no longer be worked on.
                'is_correct' => $this->status === AttemptStatus::InProgress ? null : $a->is_correct,
                'marks_awarded' => $this->status === AttemptStatus::InProgress ? null : $a->marks_awarded,
            ])),
            'created_at' => $this->created_at,
        ];
    }
}
