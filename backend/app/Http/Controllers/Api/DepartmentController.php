<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreDepartmentRequest;
use App\Models\Department;
use App\Services\AuditLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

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
            // Unique across departments, except this one: the edit form sends
            // the department's own unchanged code with every save.
            'code' => ['sometimes', 'string', 'max:32', Rule::unique('departments', 'code')->ignore($department)],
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
