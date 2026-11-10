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
            // Exam lab: who is blocked by wrong codes, and test-day notes.
            'invitations as blocked_count' => fn ($q) => $q->where('blocked_until', '>', now()),
            'notes',
        ];
    }

    /**
     * The quiz list, optionally narrowed:
     *   status          scheduled | open | closed | closed_today
     *   directorate_id  invigilators only (moderators always see their own)
     *   search          part of the title
     *   closed_days     with status=closed: closed within this many days
     */
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Quiz::class);
        $user = $request->user();
        $status = (string) $request->query('status', '');
        $search = trim((string) $request->query('search', ''));
        $days = (int) $request->query('closed_days', 0);

        $quizzes = Quiz::query()
            // Moderators see their own directorate's quizzes; invigilators every one.
            ->when(! $user->isInvigilator(), fn ($q) => $q->where('directorate_id', $user->directorate_id))
            ->when($user->isInvigilator() && $request->filled('directorate_id'), fn ($q) => $q->where('directorate_id', (int) $request->query('directorate_id')))
            ->when($search !== '', fn ($q) => $q->where('title', 'like', "%{$search}%"))
            ->tap(fn ($q) => self::filterByStatus($q, $status, $days))
            ->with(self::WITH)
            ->withCount(self::counts())
            ->paginate($this->perPage($request));

        return $this->success(QuizResource::collection($quizzes));
    }

    /**
     * Each status in the order an invigilator wants it: open quizzes by which
     * closes first, upcoming by which opens first, closed most recent first.
     *
     * @param \Illuminate\Database\Eloquent\Builder<Quiz> $query
     */
    private static function filterByStatus($query, string $status, int $days): void
    {
        $now = now();

        match ($status) {
            'open' => $query->where('opens_at', '<=', $now)->where('closes_at', '>=', $now)->orderBy('closes_at'),
            'scheduled' => $query->where('opens_at', '>', $now)->orderBy('opens_at'),
            'closed_today' => $query->where('closes_at', '<', $now)->where('closes_at', '>=', $now->copy()->startOfDay())->latest('closes_at'),
            'closed' => $query->where('closes_at', '<', $now)
                ->when($days > 0, fn ($q) => $q->where('closes_at', '>=', $now->copy()->subDays($days)))
                ->latest('closes_at'),
            default => $query->latest('opens_at'),
        };
        $query->latest('id');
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
