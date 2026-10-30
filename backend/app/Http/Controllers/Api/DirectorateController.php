<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Directorate;
use App\Services\AuditLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DirectorateController extends Controller
{
    /**
     * Dropdown sources may return more rows in one go than paginated screens,
     * so this is intentionally higher than the screen default.
     */
    public const MAX_PER_PAGE = 500;

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Directorate::class);

        return $this->success(Directorate::query()->paginate($this->perPage($request, 15, self::MAX_PER_PAGE)));
    }

    public function show(Directorate $directorate): JsonResponse
    {
        $this->authorize('view', $directorate);

        return $this->success($directorate);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', Directorate::class);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'code' => ['nullable', 'string', 'max:32', 'unique:directorates,code'],
            'description' => ['nullable', 'string'],
            'status' => ['sometimes', 'in:active,inactive'],
        ]);

        $directorate = Directorate::create($data);

        AuditLogService::log($request->user(), 'directorate.created', $directorate, null, $directorate->toArrayWithDefaults());

        return $this->success($directorate, 'Directorate created.', 201);
    }

    public function update(Request $request, Directorate $directorate): JsonResponse
    {
        $this->authorize('update', $directorate);

        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'code' => ['sometimes', 'nullable', 'string', 'max:32', 'unique:directorates,code,' . $directorate->id],
            'description' => ['nullable', 'string'],
            'status' => ['sometimes', 'in:active,inactive'],
        ]);

        $old = $directorate->toArrayWithDefaults();
        $directorate->update($data);

        AuditLogService::log($request->user(), 'directorate.updated', $directorate, $old, $directorate->toArrayWithDefaults());

        return $this->success($directorate, 'Directorate updated.');
    }

    public function destroy(Request $request, Directorate $directorate): JsonResponse
    {
        $this->authorize('delete', $directorate);

        $old = $directorate->toArrayWithDefaults();
        $directorate->delete();

        AuditLogService::log($request->user(), 'directorate.deleted', $directorate, $old, null);

        return $this->success(null, 'Directorate deleted.');
    }
}
