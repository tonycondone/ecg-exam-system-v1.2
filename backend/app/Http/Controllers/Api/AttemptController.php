<?php

namespace App\Http\Controllers\Api;

use App\Enums\AttemptResult;
use App\Enums\AttemptStatus;
use App\Enums\ExamStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\SubmitAnswerRequest;
use App\Http\Resources\ExamAttemptResource;
use App\Models\AttemptAnswer;
use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Services\AuditLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AttemptController extends Controller
{
    /**
     * Start (or resume) an attempt for a published exam. One attempt per
     * exam per candidate, enforced by the unique(exam_id, user_id)
     * constraint on exam_attempts.
     *
     * Cohort enforcement lives here (mirroring GET /exams/mine): a
     * candidate may only attempt an exam that is cohort-less or assigned
     * to a cohort they belong to. Without this check a candidate could
     * bypass the /exams/mine filter by POSTing directly to this endpoint.
     */
    public function start(Request $request, Exam $exam): JsonResponse
    {
        if ($exam->status !== ExamStatus::Published) {
            return $this->error('Exam is not open for attempts.', [], 422);
        }

        $user = $request->user();
        if ($user->isCandidate()
            && $exam->cohort_id !== null
            && ! $user->cohorts()->whereKey($exam->cohort_id)->exists()) {
            return $this->error('You are not assigned to this exam.', [], 403);
        }

        $attempt = ExamAttempt::firstOrCreate(
            ['exam_id' => $exam->id, 'user_id' => $request->user()->id],
            ['started_at' => now(), 'status' => AttemptStatus::InProgress],
        );

        $attempt->load(['exam.examQuestions.questionVersion']);

        AuditLogService::log($request->user(), 'exam_attempt.started', $attempt);

        return $this->success(new ExamAttemptResource($attempt), 'Attempt started.', 201);
    }

    /**
     * Resolve the candidate's own attempt for an exam without knowing its
     * id. GET /attempts/mine?exam_id=123. The literal "mine" segment must
     * stay routed ahead of GET /attempts/{attempt} so it is never treated
     * as a binding attempt id.
     */
    public function mine(Request $request): JsonResponse
    {
        $data = $request->validate([
            'exam_id' => ['required', 'integer', 'exists:exams,id'],
        ]);

        $attempt = ExamAttempt::where('user_id', $request->user()->id)
            ->where('exam_id', $data['exam_id'])
            ->first();

        if ($attempt === null) {
            return $this->error('No attempt found for this exam.', [], 404);
        }

        $attempt->load(['exam.examQuestions.questionVersion', 'answers', 'exam.examQuestions']);

        return $this->success(new ExamAttemptResource($attempt));
    }

    /**
     * Fetch an in-progress (or completed) attempt, including its frozen
     * candidate-safe question list - used when the candidate reloads the
     * exam-taking page mid-attempt.
     */
    public function show(Request $request, ExamAttempt $attempt): JsonResponse
    {
        $this->ensureOwnAttempt($request, $attempt, allowStaff: true);

        $attempt->load(['exam.examQuestions.questionVersion', 'answers', 'exam.examQuestions']);

        return $this->success(new ExamAttemptResource($attempt));
    }

    /**
     * Record (or overwrite) a candidate's answer for one question in an
     * in-progress attempt. Grading of objective question types happens
     * immediately so the eventual `submit()` can aggregate scores without
     * re-reading question content.
     */
    public function submitAnswer(SubmitAnswerRequest $request, ExamAttempt $attempt): JsonResponse
    {
        $this->ensureOwnAttempt($request, $attempt);

        if ($attempt->status !== AttemptStatus::InProgress) {
            return $this->error('Attempt is no longer in progress.', [], 422);
        }

        // The countdown in the SPA is only a UI affordance: the server has to
        // enforce started_at + duration_minutes itself, otherwise a candidate
        // can keep writing answers through direct API calls after time is up.
        if ($this->isPastDeadline($attempt)) {
            return $this->error('The time for this attempt has expired - answers are no longer accepted.', [], 422);
        }

        $examQuestion = $attempt->exam->examQuestions()
            ->where('question_id', $request->validated('question_id'))
            ->firstOrFail();

        $version = $examQuestion->questionVersion;
        $answer = $request->validated('answer');

        $isCorrect = null;
        $marksAwarded = null;

        if (in_array($version->question_type->value, ['mcq', 'true_false'], true) && $answer !== null) {
            $isCorrect = trim((string) $answer) === trim((string) $version->correct_answer);
            $marksAwarded = $isCorrect ? $examQuestion->marks : 0;
        }

        $attemptAnswer = AttemptAnswer::updateOrCreate(
            ['attempt_id' => $attempt->id, 'question_id' => $examQuestion->question_id],
            [
                'question_version_id' => $version->id,
                'answer' => $answer,
                'is_correct' => $isCorrect,
                'marks_awarded' => $marksAwarded,
                'answered_at' => now(),
            ],
        );

        // Audit each answer submission so the attempt's answer history is
        // either reconstructable from audit rows alone (no reliance on the raw
        // attempt_answers table).
        AuditLogService::log(
            $request->user(),
            'exam_answer.submitted',
            $attempt,
            null,
            [
                'question_id' => $examQuestion->question_id,
                'answer' => $answer,
                'is_correct' => $isCorrect,
                'marks_awarded' => $marksAwarded,
            ],
        );

        // Grading still happens server-side above, but the result is not
        // echoed back while the attempt is open: is_correct/marks_awarded are
        // nulled out so probing an answer cannot reveal the answer key.
        return $this->success([
            'id' => $attemptAnswer->id,
            'attempt_id' => $attemptAnswer->attempt_id,
            'question_id' => $attemptAnswer->question_id,
            'question_version_id' => $attemptAnswer->question_version_id,
            'answer' => $attemptAnswer->answer,
            'is_correct' => null,
            'marks_awarded' => null,
            'answered_at' => $attemptAnswer->answered_at,
        ], 'Answer recorded.');
    }

    /**
     * Finalise the attempt: mark it submitted, then grade objective
     * questions and compute score/percentage/result. Essay questions
     * (marks_awarded still null) leave the attempt in `submitted` rather
     * than `graded` until a reviewer scores them manually.
     */
    public function submit(Request $request, ExamAttempt $attempt): JsonResponse
    {
        $this->ensureOwnAttempt($request, $attempt);

        if ($attempt->status !== AttemptStatus::InProgress) {
            return $this->error('Attempt is no longer in progress.', [], 422);
        }

        return DB::transaction(function () use ($attempt) {
            $attempt->update([
                'submitted_at' => now(),
                'status' => AttemptStatus::Submitted,
            ]);

            $totalMarks = $attempt->exam->examQuestions()->sum('marks');
            $hasUngraded = $attempt->answers()->whereNull('marks_awarded')->exists()
                || $attempt->exam->examQuestions()->count() > $attempt->answers()->count();

            if (! $hasUngraded && $totalMarks > 0) {
                $scored = (float) $attempt->answers()->sum('marks_awarded');
                $percentage = round(($scored / $totalMarks) * 100, 2);

                $attempt->update([
                    'status' => AttemptStatus::Graded,
                    'score' => $scored,
                    'percentage' => $percentage,
                    'result' => $percentage >= $attempt->exam->pass_mark ? AttemptResult::Pass : AttemptResult::Fail,
                ]);
            }

            AuditLogService::log($attempt->candidate, 'exam_attempt.submitted', $attempt);

            return $this->success(new ExamAttemptResource($attempt->fresh(['answers', 'exam', 'exam.examQuestions'])), 'Attempt submitted.');
        });
    }

    public function result(Request $request, ExamAttempt $attempt): JsonResponse
    {
        $this->ensureOwnAttempt($request, $attempt, allowStaff: true);

        return $this->success(new ExamAttemptResource($attempt->load(['answers', 'exam', 'exam.examQuestions'])));
    }

    private function ensureOwnAttempt(Request $request, ExamAttempt $attempt, bool $allowStaff = false): void
    {
        $user = $request->user();

        if ($attempt->user_id === $user->id) {
            return;
        }

        if ($allowStaff && in_array($user->role->value, ['admin', 'superadmin', 'it-admin'], true)) {
            return;
        }

        // Non-owner, non-staff caller: 403. Record the attempt so the audit
        // trail shows who probed someone else's attempt.
        AuditLogService::logFailedAuthorization(
            $user,
            'attempt.view',
            $attempt,
        );

        abort(403, 'This action is unauthorized.');
    }

    /**
     * Deadline is started_at + the exam's duration_minutes (the same value
     * ExamAttemptResource exposes as `expires_at`). Deliberately evaluated on
     * the server so late answers are rejected rather than trusted.
     *
     * Note that finalising (`submit()`) stays allowed after the deadline -
     * answers are already frozen at that point, and rejecting the submission
     * would strand the attempt in `in_progress` forever.
     */
    private function isPastDeadline(ExamAttempt $attempt): bool
    {
        if ($attempt->started_at === null) {
            return false;
        }

        $expiresAt = $attempt->started_at->copy()->addMinutes($attempt->exam->duration_minutes);

        return now()->greaterThan($expiresAt);
    }
}
