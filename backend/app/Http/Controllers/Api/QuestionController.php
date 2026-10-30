<?php

namespace App\Http\Controllers\Api;

use App\Enums\QuestionStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\RejectQuestionRequest;
use App\Http\Requests\StoreQuestionRequest;
use App\Http\Requests\UpdateQuestionRequest;
use App\Http\Resources\QuestionResource;
use App\Models\Question;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\QuestionService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

class QuestionController extends Controller
{
    public function __construct(private QuestionService $questions) {}

    /**
     * What a user may list (QuestionPolicy::canSee): an admin only the
     * questions they wrote; a superadmin every question in their directorate
     * except other people's drafts. (IT admins never get here -
     * QuestionPolicy::viewAny refuses them.).
     */
    private function scopeToUser(Builder $query, User $user): void
    {
        if ($user->role !== UserRole::Moderator) {
            $query->where('created_by', $user->id);

            return;
        }

        $query->where('directorate_id', $user->directorate_id)
            ->where(fn (Builder $q) => $q
                ->where('status', '!=', QuestionStatus::Draft->value)
                ->orWhere('created_by', $user->id));
    }

    /**
     * List questions visible to the user (see scopeToUser), with filters.
     */
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Question::class);

        $user = $request->user();
        $query = Question::query()
            // jobRole/subject/creator back the SPA list columns; currentVersion
            // backs the question text.
            ->with(['jobRole', 'subject', 'creator', 'currentVersion']);

        $this->scopeToUser($query, $user);

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        if ($subjectId = $request->query('subject_id')) {
            $query->where('subject_id', $subjectId);
        }

        if ($jobRoleId = $request->query('job_role_id')) {
            $query->where('job_role_id', $jobRoleId);
        }

        if ($search = $request->query('search')) {
            $query->whereHas('currentVersion', fn ($q) => $q->where('question_text', 'like', "%{$search}%"));
        }

        // Difficulty lives on question_versions, not questions - filter
        // through the relation (mirrors the blueprint-pool counting).
        if ($difficulty = $request->query('difficulty')) {
            $query->whereHas('currentVersion', fn ($q) => $q->where('difficulty', $difficulty));
        }

        // Newest first. With the author/directorate + status filter above this
        // reads straight off questions_author_status_updated_index or
        // questions_directorate_status_updated_index, already in order.
        $questions = $query->latest('updated_at')->latest('id')->paginate($this->perPage($request));

        return $this->success(QuestionResource::collection($questions));
    }

    /**
     * Archive a question (admin control): pulls it out of the active
     * generation pool without destroying history. Only approved or
     * rejected questions can be archived - drafts/pending items still
     * belong to their author's workflow.
     */
    public function archive(Request $request, Question $question): JsonResponse
    {
        $this->authorize('archive', $question);

        try {
            $question = $this->questions->archive($question, $request->user());
        } catch (RuntimeException $e) {
            return $this->error($e->getMessage(), [], 422);
        }

        return $this->success(new QuestionResource($question), 'Question archived.');
    }

    /**
     * Restore an archived question back to its pre-archive state (only
     * approved/rejected questions can ever have been archived).
     */
    public function restore(Request $request, Question $question): JsonResponse
    {
        $this->authorize('archive', $question);

        try {
            $question = $this->questions->restore($question, $request->user());
        } catch (RuntimeException $e) {
            return $this->error($e->getMessage(), [], 422);
        }

        return $this->success(new QuestionResource($question), 'Question restored.');
    }

    /**
     * Question-bank pipeline overview for admins: how many questions sit
     * in each workflow stage (draft -> pending -> approved/rejected ->
     * archived), plus a small sample per stage for the pipeline board.
     *
     * Single endpoint, single request: the stage tiles + "review stack"
     * bars on the SPA pipeline page are all fed from this payload, so
     * admins see a live snapshot of the authoring pipeline without firing
     * five separate filtered list requests.
     */
    public function pipeline(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Question::class);

        $user = $request->user();
        $query = Question::query();

        $this->scopeToUser($query, $user);

        $counts = [
            'draft' => (clone $query)->where('status', QuestionStatus::Draft)->count(),
            'pending' => (clone $query)->where('status', QuestionStatus::Pending)->count(),
            'approved' => (clone $query)->where('status', QuestionStatus::Approved)->count(),
            'rejected' => (clone $query)->where('status', QuestionStatus::Rejected)->count(),
            'archived' => (clone $query)->where('status', QuestionStatus::Archived)->count(),
        ];

        $total = array_sum($counts);

        $samples = collect([
            QuestionStatus::Pending,
            QuestionStatus::Draft,
            QuestionStatus::Rejected,
        ])->mapWithKeys(fn (QuestionStatus $status) => [
            $status->value => $query->clone()
                ->where('status', $status)
                ->with(['subject', 'creator', 'currentVersion'])
                ->latest('updated_at')
                ->limit(5)
                ->get()
                ->map(fn (Question $q) => [
                    'id' => $q->id,
                    'question_text' => $q->currentVersion?->question_text,
                    'difficulty' => $q->currentVersion?->difficulty?->value,
                    'subject' => $q->subject?->name,
                    'author' => $q->creator?->name,
                    'updated_at' => $q->updated_at?->toISOString(),
                ]),
        ]);

        return $this->success([
            'counts' => $counts,
            'total' => $total,
            'samples' => $samples,
        ]);
    }

    /**
     * Pending questions awaiting this superadmin's review, scoped to
     * their directorate. Thin wrapper around `index()`'s scoping so the
     * frontend has a dedicated, semantically clear endpoint rather than
     * needing to know to pass `status=pending` itself.
     */
    public function approvalQueue(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Question::class);
        abort_unless($request->user()->role === UserRole::Moderator, 403, 'Only exam moderators review questions.');

        $user = $request->user();
        $query = Question::query()
            ->with(['jobRole', 'subject', 'creator', 'currentVersion'])
            ->where('status', QuestionStatus::Pending);

        $this->scopeToUser($query, $user);

        // Longest-waiting first, so reviews happen in the order questions were
        // sent. Reads questions_directorate_status_updated_index from the start.
        $questions = $query->oldest('updated_at')->oldest('id')->paginate($this->perPage($request));

        return $this->success(QuestionResource::collection($questions));
    }

    public function store(StoreQuestionRequest $request): JsonResponse
    {
        $question = $this->questions->create($request->validated(), $request->user());

        return $this->success(new QuestionResource($question->load(['jobRole', 'subject'])), 'Question created.', 201);
    }

    public function show(Question $question): JsonResponse
    {
        $this->authorize('view', $question);

        return $this->success(new QuestionResource($question->load(['currentVersion', 'jobRole', 'subject', 'creator'])));
    }

    public function update(UpdateQuestionRequest $request, Question $question): JsonResponse
    {
        $question = $this->questions->update($question, $request->validated(), $request->user());

        return $this->success(new QuestionResource($question), 'Question updated.');
    }

    public function destroy(Request $request, Question $question): JsonResponse
    {
        $this->authorize('delete', $question);

        $old = $question->toArrayWithDefaults();

        $question->delete();

        AuditLogService::log($request->user(), 'question.deleted', $question, $old, null);

        return $this->success(null, 'Question deleted.');
    }

    public function submit(Request $request, Question $question): JsonResponse
    {
        $this->authorize('submit', $question);

        $question = $this->questions->submit($question, $request->user());

        return $this->success(new QuestionResource($question), 'Question submitted for review.');
    }

    public function approve(Request $request, Question $question): JsonResponse
    {
        $this->authorize('approve', $question);

        $data = $request->validate(['comment' => ['nullable', 'string']]);

        $question = $this->questions->approve($question, $request->user(), $data['comment'] ?? null);

        return $this->success(new QuestionResource($question), 'Question approved.');
    }

    public function reject(RejectQuestionRequest $request, Question $question): JsonResponse
    {
        $question = $this->questions->reject($question, $request->user(), $request->validated('comment'));

        return $this->success(new QuestionResource($question), 'Question rejected.');
    }
}
