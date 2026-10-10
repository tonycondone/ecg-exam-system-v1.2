<?php

namespace App\Http\Controllers\Api;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Resources\CohortResource;
use App\Models\Cohort;
use App\Models\User;
use App\Services\AuditLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Cohort management: named groups of candidates scoped to a training
 * program. Exams reference a cohort; candidates only see published exams
 * whose cohort they belong to (or that have no cohort assigned, which
 * makes them visible to everyone on that program).
 */
class CohortController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Cohort::class);

        $query = Cohort::query()->with('trainingProgram')->withCount('users');

        if ($programId = $request->query('training_program_id')) {
            $query->where('training_program_id', $programId);
        }

        $cohorts = $query->orderBy('name')->get();

        return $this->success(CohortResource::collection($cohorts));
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', Cohort::class);

        $data = $request->validate([
            'training_program_id' => ['required', 'exists:training_programs,id'],
            'name' => ['required', 'string', 'max:255'],
        ]);

        $cohort = Cohort::create($data);

        AuditLogService::log($request->user(), 'cohort.created', $cohort, null, $cohort->toArray());

        return $this->success(new CohortResource($cohort->load('trainingProgram')), 'Cohort created.', 201);
    }

    public function show(Cohort $cohort): JsonResponse
    {
        $this->authorize('view', $cohort);

        return $this->success(new CohortResource($cohort->load(['trainingProgram', 'users'])));
    }

    public function update(Request $request, Cohort $cohort): JsonResponse
    {
        $this->authorize('update', $cohort);

        $data = $request->validate([
            'training_program_id' => ['sometimes', 'exists:training_programs,id'],
            'name' => ['sometimes', 'string', 'max:255'],
        ]);

        $old = $cohort->toArray();
        $cohort->update($data);

        AuditLogService::log($request->user(), 'cohort.updated', $cohort, $old, $cohort->fresh()->toArray());

        return $this->success(new CohortResource($cohort->fresh()->load('trainingProgram')), 'Cohort updated.');
    }

    public function destroy(Request $request, Cohort $cohort): JsonResponse
    {
        $this->authorize('delete', $cohort);

        $old = $cohort->toArray();
        $cohort->delete();

        AuditLogService::log($request->user(), 'cohort.deleted', $cohort, $old, null);

        return $this->success(null, 'Cohort deleted.');
    }

    /**
     * Attach one or more candidates to the cohort.
     */
    public function attachUsers(Request $request, Cohort $cohort): JsonResponse
    {
        $this->authorize('update', $cohort);

        $data = $request->validate([
            'user_ids' => ['required', 'array', 'min:1'],
            'user_ids.*' => [
                'required',
                'integer',
                'distinct',
                // Membership is only meaningful for candidates.
                function ($attribute, $value, $fail) {
                    if (! User::whereKey($value)->where('role', UserRole::Candidate->value)->exists()) {
                        $fail("User {$value} is not a candidate.");
                    }
                },
            ],
        ]);

        $cohort->users()->syncWithoutDetaching($data['user_ids']);

        AuditLogService::log($request->user(), 'cohort.users_added', $cohort, null, $data);

        return $this->success(new CohortResource($cohort->load(['trainingProgram', 'users'])), 'Candidates added to cohort.');
    }

    /**
     * Remove candidates from the cohort.
     */
    public function detachUsers(Request $request, Cohort $cohort): JsonResponse
    {
        $this->authorize('update', $cohort);

        $data = $request->validate([
            'user_ids' => ['required', 'array', 'min:1'],
            'user_ids.*' => ['required', 'integer', 'distinct'],
        ]);

        $cohort->users()->detach($data['user_ids']);

        AuditLogService::log($request->user(), 'cohort.users_removed', $cohort, null, $data);

        return $this->success(new CohortResource($cohort->load(['trainingProgram', 'users'])), 'Candidates removed from cohort.');
    }

    /**
     * TODO(integration): the SPA cohort-management page should add a
     * program-scoped cohort picker here via GET /api/v1/cohorts
     * ?training_program_id={id} (already supported by index()).
     */
}
