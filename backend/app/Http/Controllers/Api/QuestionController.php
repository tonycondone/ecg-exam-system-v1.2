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
use App\Services\QuestionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

class QuestionController extends Controller
{
    public function __construct(private QuestionService $questions) {}

    /**
     * List questions. Non it-admin users are always scoped to their own
     * directorate - the `directorate_id` query param can only narrow
     * further, never widen, access. it-admin has no directorate_id and
     * may legitimately pass the filter to inspect any directorate.
     */
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Question::class);

        $user = $request->user();
        $query = Question::query()
            // subject/topic/creator back the SPA list columns (subject name,
            // author name); currentVersion backs the question text.
            ->with(['subject', 'topic', 'creator', 'currentVersion']);

        if ($user->role !== UserRole::ItAdmin) {
            $query->where('directorate_id', $user->directorate_id);
        } elseif ($directorateId = $request->query('directorate_id')) {
            $query->where('directorate_id', $directorateId);
        }

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        if ($subjectId = $request->query('subject_id')) {
            $query->where('subject_id', $subjectId);
        }

        if ($topicId = $request->query('topic_id')) {
            $query->where('topic_id', $topicId);
        }

        if ($search = $request->query('search')) {
            $query->whereHas('currentVersion', fn ($q) => $q->where('question_text', 'like', "%{$search}%"));
        }

        // Difficulty lives on question_versions, not questions - filter
        // through the relation (mirrors the blueprint-pool counting).
        if ($difficulty = $request->query('difficulty')) {
            $query->whereHas('currentVersion', fn ($q) => $q->where('difficulty', $difficulty));
        }

        $questions = $query->paginate($request->integer('per_page', 15));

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

        if ($user->role !== UserRole::ItAdmin) {
            $query->where('directorate_id', $user->directorate_id);
        } elseif ($directorateId = $request->query('directorate_id')) {
            $query->where('directorate_id', $directorateId);
        }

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

        $user = $request->user();
        $query = Question::query()
            ->with(['subject', 'topic', 'creator', 'currentVersion'])
            ->where('status', QuestionStatus::Pending);

        if ($user->role !== UserRole::ItAdmin) {
            $query->where('directorate_id', $user->directorate_id);
        }

        $questions = $query->paginate($request->integer('per_page', 15));

        return $this->success(QuestionResource::collection($questions));
    }

    public function store(StoreQuestionRequest $request): JsonResponse
    {
        $question = $this->questions->create($request->validated(), $request->user());

        return $this->success(new QuestionResource($question), 'Question created.', 201);
    }

    public function show(Question $question): JsonResponse
    {
        $this->authorize('view', $question);

        return $this->success(new QuestionResource($question->load('currentVersion')));
    }

    public function update(UpdateQuestionRequest $request, Question $question): JsonResponse
    {
        $question = $this->questions->update($question, $request->validated(), $request->user());

        return $this->success(new QuestionResource($question), 'Question updated.');
    }

    public function destroy(Request $request, Question $question): JsonResponse
    {
        $this->authorize('delete', $question);

        $old = $question->toArray();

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
