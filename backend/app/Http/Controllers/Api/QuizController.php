<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\QuizRequest;
use App\Http\Resources\QuizResource;
use App\Models\Quiz;
use App\Models\QuizInvitation;
use App\Services\AuditLogService;
use App\Services\QuizMarker;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Exam moderators: recruitment quizzes for their own directorate, each built
 * on a drawn question set. Candidates, codes and attempts come later
 * (quiz_invitations, quiz_attempts).
 */
class QuizController extends Controller
{
    private const WITH = ['directorate', 'jobRole', 'questionSet', 'subject', 'creator'];

    /**
     * @return array<int|string, mixed>
     */
    private static function counts(): array
    {
        return [
            'invitations',
            'attempts',
            // "Send codes (n)": not sent yet, or the email failed.
            'invitations as codes_to_send_count' => fn ($q) => $q
                ->whereIn('email_status', [QuizInvitation::EMAIL_NOT_SENT, QuizInvitation::EMAIL_FAILED])
                ->whereDoesntHave('attempt'),
            'invitations as codes_sending_count' => fn ($q) => $q->where('email_status', QuizInvitation::EMAIL_QUEUED),
            // Results summary.
            'attempts as submitted_count' => fn ($q) => $q->whereNotNull('submitted_at'),
            'attempts as passed_count' => fn ($q) => $q->whereNotNull('submitted_at')->where('passed', true),
        ];
    }

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Quiz::class);

        // Moderators see their own directorate's quizzes; invigilators every one.
        $quizzes = Quiz::query()
            ->when(! $request->user()->isInvigilator(), fn ($q) => $q->where('directorate_id', $request->user()->directorate_id))
            ->with(self::WITH)
            ->withCount(self::counts())
            ->latest('opens_at')
            ->latest('id')
            ->paginate($this->perPage($request));

        return $this->success(QuizResource::collection($quizzes));
    }

    public function store(QuizRequest $request): JsonResponse
    {
        $quiz = Quiz::create([
            ...$request->validated(),
            'directorate_id' => $request->user()->directorate_id,
            'created_by' => $request->user()->id,
        ]);

        AuditLogService::log($request->user(), 'quiz.created', $quiz, null, $quiz->toArrayWithDefaults());

        return $this->success($this->present($quiz), 'Quiz created.', 201);
    }

    public function show(Quiz $quiz, QuizMarker $marker): JsonResponse
    {
        $this->authorize('view', $quiz);

        // The results summary counts anyone whose time ran out.
        $marker->submitExpiredFor($quiz);

        return $this->success($this->present($quiz));
    }

    public function update(QuizRequest $request, Quiz $quiz): JsonResponse
    {
        $old = $quiz->toArrayWithDefaults();
        $quiz->update($request->validated());

        AuditLogService::log($request->user(), 'quiz.updated', $quiz, $old, $quiz->fresh()->toArrayWithDefaults());

        return $this->success($this->present($quiz), 'Quiz saved.');
    }

    /**
     * Only before anyone has started: afterwards the results are history.
     */
    public function destroy(Request $request, Quiz $quiz): JsonResponse
    {
        $this->authorize('delete', $quiz);

        if ($quiz->hasStarted()) {
            return $this->error('Candidates have already started this quiz, so it can no longer be deleted.', [], 422);
        }

        $old = $quiz->toArrayWithDefaults();
        $quiz->delete();

        AuditLogService::log($request->user(), 'quiz.deleted', $quiz, $old, null);

        return $this->success(null, 'Quiz deleted.');
    }

    private function present(Quiz $quiz): QuizResource
    {
        return new QuizResource($quiz->load(self::WITH)->loadCount(self::counts())
            ->loadAvg(['attempts as average_percent' => fn ($q) => $q->whereNotNull('submitted_at')], 'percent'));
    }
}
