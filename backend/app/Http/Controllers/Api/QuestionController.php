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

        $questions = $query->paginate($request->integer('per_page', 15));

        return $this->success(QuestionResource::collection($questions));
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
