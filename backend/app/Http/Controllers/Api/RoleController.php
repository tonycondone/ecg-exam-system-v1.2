<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Directorate;
use App\Models\JobRole;
use App\Services\AuditLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Manages `job_roles` (nested under a Directorate), e.g.
 * GET /directorates/{directorate}/roles
 * The URL segment stays "roles" per the original spec's endpoint naming,
 * while the underlying model/table is `JobRole` / `job_roles`.
 */
class RoleController extends Controller
{
    public function index(Directorate $directorate): JsonResponse
    {
        $this->authorize('viewAny', JobRole::class);

        return $this->success($directorate->jobRoles()->paginate(15));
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
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'status' => ['sometimes', 'in:active,inactive'],
        ]);

        $data['directorate_id'] = $directorate->id;

        $role = JobRole::create($data);

        AuditLogService::log($request->user(), 'job_role.created', $role, null, $role->toArray());

        return $this->success($role, 'Job role created.', 201);
    }

    public function update(Request $request, Directorate $directorate, JobRole $role): JsonResponse
    {
        $this->ensureRoleBelongsToDirectorate($directorate, $role);
        $this->authorize('update', $role);

        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'status' => ['sometimes', 'in:active,inactive'],
        ]);

        $old = $role->toArray();
        $role->update($data);

        AuditLogService::log($request->user(), 'job_role.updated', $role, $old, $role->toArray());

        return $this->success($role, 'Job role updated.');
    }

    public function destroy(Request $request, Directorate $directorate, JobRole $role): JsonResponse
    {
        $this->ensureRoleBelongsToDirectorate($directorate, $role);
        $this->authorize('delete', $role);

        $old = $role->toArray();
        $role->delete();

        AuditLogService::log($request->user(), 'job_role.deleted', $role, $old, null);

        return $this->success(null, 'Job role deleted.');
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
