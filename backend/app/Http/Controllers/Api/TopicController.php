<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Topic;
use App\Services\AuditLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TopicController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Topic::class);

        return $this->success(Topic::query()->paginate($request->integer('per_page', 15)));
    }

    public function show(Topic $topic): JsonResponse
    {
        $this->authorize('view', $topic);

        return $this->success($topic);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', Topic::class);

        $data = $request->validate([
            'subject_id' => ['required', 'exists:subjects,id'],
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'status' => ['sometimes', 'in:active,inactive'],
        ]);

        $topic = Topic::create($data);

        AuditLogService::log($request->user(), 'topic.created', $topic, null, $topic->toArray());

        return $this->success($topic, 'Topic created.', 201);
    }

    public function update(Request $request, Topic $topic): JsonResponse
    {
        $this->authorize('update', $topic);

        $data = $request->validate([
            'subject_id' => ['sometimes', 'exists:subjects,id'],
            'name' => ['sometimes', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'status' => ['sometimes', 'in:active,inactive'],
        ]);

        $old = $topic->toArray();
        $topic->update($data);

        AuditLogService::log($request->user(), 'topic.updated', $topic, $old, $topic->toArray());

        return $this->success($topic, 'Topic updated.');
    }

    public function destroy(Request $request, Topic $topic): JsonResponse
    {
        $this->authorize('delete', $topic);

        $old = $topic->toArray();
        $topic->delete();

        AuditLogService::log($request->user(), 'topic.deleted', $topic, $old, null);

        return $this->success(null, 'Topic deleted.');
    }
}
