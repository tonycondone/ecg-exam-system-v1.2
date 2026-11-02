<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Directorate;
use App\Models\JobRole;
use App\Services\AuditLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Manages `job_roles` (nested under a Directorate), e.g.
 * GET /directorates/{directorate}/roles
 * The URL segment stays "roles" per the original spec's endpoint naming,
 * while the underlying model/table is `JobRole` / `job_roles`.
 */
class RoleController extends Controller
{
    /**
     * Dropdown sources may return more rows in one go than paginated screens,
     * so this is intentionally higher than the screen default.
     */
    public const MAX_PER_PAGE = 500;

    public function index(Request $request, Directorate $directorate): JsonResponse
    {
        $this->authorize('viewAny', JobRole::class);

        return $this->success($directorate->jobRoles()->orderBy('name')->paginate($this->perPage($request, 15, self::MAX_PER_PAGE_REFERENCE)));
    }

    public function show(Directorate $directorate, JobRole $role): JsonResponse
    {
        $this->ensureRoleBelongsToDirectorate($directorate, $role);
        $this->authorize('view', $role);

        return $this->success($role);
    }

    public function store(Request $request, Directorate $directorate): JsonResponse
    {
        $this->authorize('create', JobRole::class);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255', $this->uniqueIn($directorate)],
            'description' => ['nullable', 'string'],
            'status' => ['sometimes', 'in:active,inactive'],
        ], $this->duplicateMessage($request));

        $data['directorate_id'] = $directorate->id;

        $role = JobRole::create($data);

        AuditLogService::log($request->user(), 'job_role.created', $role, null, $role->toArrayWithDefaults());

        return $this->success($role, 'Job role created.', 201);
    }

    public function update(Request $request, Directorate $directorate, JobRole $role): JsonResponse
    {
        $this->ensureRoleBelongsToDirectorate($directorate, $role);
        $this->authorize('update', $role);

        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:255', $this->uniqueIn($directorate)->ignore($role->id)],
            'description' => ['nullable', 'string'],
            'status' => ['sometimes', 'in:active,inactive'],
        ], $this->duplicateMessage($request));

        $old = $role->toArrayWithDefaults();
        $role->update($data);

        AuditLogService::log($request->user(), 'job_role.updated', $role, $old, $role->fresh()->toArrayWithDefaults());

        return $this->success($role, 'Job role updated.');
    }

    public function destroy(Request $request, Directorate $directorate, JobRole $role): JsonResponse
    {
        $this->ensureRoleBelongsToDirectorate($directorate, $role);
        $this->authorize('delete', $role);

        // Questions belong to a job role; the bank must not lose them.
        if ($count = $role->questions()->count()) {
            return $this->error("{$role->name} has {$count} question" . ($count === 1 ? '' : 's') . " in the bank, so it can't be deleted.", [], 422);
        }

        $old = $role->toArrayWithDefaults();
        $role->delete();

        AuditLogService::log($request->user(), 'job_role.deleted', $role, $old, null);

        return $this->success(null, 'Job role deleted.');
    }

    /**
     * Job role names are unique within a directorate (two directorates may both have a Lineman).
     */
    private function uniqueIn(Directorate $directorate): \Illuminate\Validation\Rules\Unique
    {
        return Rule::unique('job_roles', 'name')->where('directorate_id', $directorate->id);
    }

    private function duplicateMessage(Request $request): array
    {
        return ['name.unique' => trim((string) $request->input('name')) . ' already exists in this directorate.'];
    }

    /**
     * The nested URL is the source of truth: /directorates/{directorate}/roles/{role}
     * must not be usable to read or mutate a job role that belongs to a
     * different directorate.
     */
    private function ensureRoleBelongsToDirectorate(Directorate $directorate, JobRole $role): void
    {
        abort_unless($role->directorate_id === $directorate->id, 404, 'Resource not found.');
    }
}
