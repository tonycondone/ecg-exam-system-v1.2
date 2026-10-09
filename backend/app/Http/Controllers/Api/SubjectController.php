<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Subject;
use App\Services\AuditLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SubjectController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Subject::class);

        return $this->success(Subject::query()->paginate($request->integer('per_page', 15)));
    }

    public function show(Subject $subject): JsonResponse
    {
        $this->authorize('view', $subject);

        return $this->success($subject);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', Subject::class);

        $data = $request->validate([
            'training_program_id' => ['required', 'exists:training_programs,id'],
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'status' => ['sometimes', 'in:active,inactive'],
        ]);

        $subject = Subject::create($data);

        AuditLogService::log($request->user(), 'subject.created', $subject, null, $subject->toArray());

        return $this->success($subject, 'Subject created.', 201);
    }

    public function update(Request $request, Subject $subject): JsonResponse
    {
        $this->authorize('update', $subject);

        $data = $request->validate([
            'training_program_id' => ['sometimes', 'exists:training_programs,id'],
            'name' => ['sometimes', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'status' => ['sometimes', 'in:active,inactive'],
        ]);

        $old = $subject->toArray();
        $subject->update($data);

        AuditLogService::log($request->user(), 'subject.updated', $subject, $old, $subject->toArray());

        return $this->success($subject, 'Subject updated.');
    }

    public function destroy(Request $request, Subject $subject): JsonResponse
    {
        $this->authorize('delete', $subject);

        $old = $subject->toArray();
        $subject->delete();

        AuditLogService::log($request->user(), 'subject.deleted', $subject, $old, null);

        return $this->success(null, 'Subject deleted.');
    }
}
