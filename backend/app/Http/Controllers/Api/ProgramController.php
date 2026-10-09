<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\TrainingProgram;
use App\Services\AuditLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProgramController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', TrainingProgram::class);

        return $this->success(TrainingProgram::query()->paginate($request->integer('per_page', 15)));
    }

    public function show(TrainingProgram $program): JsonResponse
    {
        $this->authorize('view', $program);

        return $this->success($program);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', TrainingProgram::class);

        $data = $request->validate([
            'directorate_id' => ['required', 'exists:directorates,id'],
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'status' => ['sometimes', 'in:active,inactive'],
        ]);

        $program = TrainingProgram::create($data);

        AuditLogService::log($request->user(), 'training_program.created', $program, null, $program->toArray());

        return $this->success($program, 'Training program created.', 201);
    }

    public function update(Request $request, TrainingProgram $program): JsonResponse
    {
        $this->authorize('update', $program);

        $data = $request->validate([
            'directorate_id' => ['sometimes', 'exists:directorates,id'],
            'name' => ['sometimes', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'status' => ['sometimes', 'in:active,inactive'],
        ]);

        $old = $program->toArray();
        $program->update($data);

        AuditLogService::log($request->user(), 'training_program.updated', $program, $old, $program->toArray());

        return $this->success($program, 'Training program updated.');
    }

    public function destroy(Request $request, TrainingProgram $program): JsonResponse
    {
        $this->authorize('delete', $program);

        $old = $program->toArray();
        $program->delete();

        AuditLogService::log($request->user(), 'training_program.deleted', $program, $old, null);

        return $this->success(null, 'Training program deleted.');
    }
}
