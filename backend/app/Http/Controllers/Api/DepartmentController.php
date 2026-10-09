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
                ->paginate($request->integer('per_page', 15)),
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

        AuditLogService::log($request->user(), 'department.created', $department, null, $department->toArray());

        return $this->success($department, 'Department created.', 201);
    }

    public function update(Request $request, Department $department): JsonResponse
    {
        $this->authorize('update', $department);

        $data = $request->validate([
            'directorate_id' => ['sometimes', 'exists:directorates,id'],
            'name' => ['sometimes', 'string', 'max:255'],
            'code' => ['sometimes', 'string', 'max:32', 'unique:departments,code,' . $department->id],
            'description' => ['nullable', 'string'],
            'status' => ['sometimes', 'in:active,inactive'],
        ]);

        $old = $department->toArray();
        $department->update($data);

        AuditLogService::log(
            $request->user(),
            'department.updated',
            $department,
            $old,
            $department->fresh()->toArray(),
        );

        return $this->success($department, 'Department updated.');
    }

    public function destroy(Request $request, Department $department): JsonResponse
    {
        $this->authorize('delete', $department);

        $old = $department->toArray();
        $department->delete();

        AuditLogService::log($request->user(), 'department.deleted', $department, $old, null);

        return $this->success(null, 'Department deleted.');
    }
}
