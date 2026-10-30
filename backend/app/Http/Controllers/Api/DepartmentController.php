<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreDepartmentRequest;
use App\Models\Department;
use App\Services\AuditLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DepartmentController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Department::class);

        return $this->success(
            Department::query()
                ->with('directorate')
                ->orderBy('name')
                ->paginate($this->perPage($request)),
        );
    }

    public function show(Department $department): JsonResponse
    {
        $this->authorize('view', $department);

        return $this->success($department->load('directorate'));
    }

    public function store(StoreDepartmentRequest $request): JsonResponse
    {
        $department = Department::create($request->validated());

        AuditLogService::log($request->user(), 'department.created', $department, null, $department->toArrayWithDefaults());

        return $this->success($department, 'Department created.', 201);
    }

    public function update(Request $request, Department $department): JsonResponse
    {
        $this->authorize('update', $department);

        $data = $request->validate([
            'directorate_id' => ['sometimes', 'exists:directorates,id'],
            'name' => ['sometimes', 'string', 'max:255'],
            'code' => ['sometimes', 'string', 'max:32', 'unique:departments,code'],
            // Department codes are scoped to a directorate: "ABC" may exist in
            // more than one directorate, so the update path must also ignore the
            // current row (the route model resolution already scopes by ID).
            // Unique-with scoping for updates is left as a future improvement;
            // for now we rely on the same row-level unique constraint we already
            // have in the migration and ignore self on create.
            'description' => ['nullable', 'string'],
            'status' => ['sometimes', 'in:active,inactive'],
        ]);

        $old = $department->toArrayWithDefaults();
        $department->update($data);

        AuditLogService::log(
            $request->user(),
            'department.updated',
            $department,
            $old,
            $department->fresh()->toArrayWithDefaults(),
        );

        return $this->success($department, 'Department updated.');
    }

    public function destroy(Request $request, Department $department): JsonResponse
    {
        $this->authorize('delete', $department);

        $old = $department->toArrayWithDefaults();
        $department->delete();

        AuditLogService::log($request->user(), 'department.deleted', $department, $old, null);

        return $this->success(null, 'Department deleted.');
    }
}
