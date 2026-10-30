<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Subject;
use App\Services\AuditLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SubjectController extends Controller
{
    /**
     * Dropdown sources may return more rows in one go than paginated screens,
     * so this is intentionally higher than the screen default.
     */
    public const MAX_PER_PAGE = 500;

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Subject::class);

        // ?job_role_id= narrows to one job role (the question editor's subject list).
        return $this->success(Subject::query()
            ->when($request->query('job_role_id'), fn ($q, $jobRoleId) => $q->where('job_role_id', $jobRoleId))
            ->orderBy('name')
            ->paginate($this->perPage($request, 15, self::MAX_PER_PAGE_REFERENCE)));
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
            'job_role_id' => ['required', 'exists:job_roles,id'],
            'name' => ['required', 'string', 'max:255', $this->uniqueIn((int) $request->input('job_role_id'))],
            'description' => ['nullable', 'string'],
            'status' => ['sometimes', 'in:active,inactive'],
        ], $this->duplicateMessage($request));

        $subject = Subject::create($data);

        AuditLogService::log($request->user(), 'subject.created', $subject, null, $subject->toArrayWithDefaults());

        return $this->success($subject, 'Subject created.', 201);
    }

    public function update(Request $request, Subject $subject): JsonResponse
    {
        $this->authorize('update', $subject);

        $data = $request->validate([
            'job_role_id' => ['sometimes', 'exists:job_roles,id'],
            'name' => ['sometimes', 'string', 'max:255', $this->uniqueIn((int) $request->input('job_role_id', $subject->job_role_id))->ignore($subject->id)],
            'description' => ['nullable', 'string'],
            'status' => ['sometimes', 'in:active,inactive'],
        ], $this->duplicateMessage($request));

        $old = $subject->toArrayWithDefaults();
        $subject->update($data);

        AuditLogService::log($request->user(), 'subject.updated', $subject, $old, $subject->fresh()->toArrayWithDefaults());

        return $this->success($subject, 'Subject updated.');
    }

    public function destroy(Request $request, Subject $subject): JsonResponse
    {
        $this->authorize('delete', $subject);

        // Questions are filed under their subject; the bank must not lose them.
        if ($count = $subject->questions()->count()) {
            return $this->error("{$subject->name} has {$count} question" . ($count === 1 ? '' : 's') . " in the bank, so it can't be deleted.", [], 422);
        }

        $old = $subject->toArrayWithDefaults();
        $subject->delete();

        AuditLogService::log($request->user(), 'subject.deleted', $subject, $old, null);

        return $this->success(null, 'Subject deleted.');
    }

    /**
     * Subject names are unique within a job role.
     */
    private function uniqueIn(int $jobRoleId): \Illuminate\Validation\Rules\Unique
    {
        return Rule::unique('subjects', 'name')->where('job_role_id', $jobRoleId);
    }

    private function duplicateMessage(Request $request): array
    {
        return ['name.unique' => trim((string) $request->input('name')) . ' already exists in this job role.'];
    }
}
