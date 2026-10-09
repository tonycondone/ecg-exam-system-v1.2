<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\GenerateQuestionSetRequest;
use App\Http\Resources\GeneratedSetResource;
use App\Models\GeneratedSet;
use App\Models\JobRole;
use App\Services\ExamGenerationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

class QuestionSetController extends Controller
{
    public function __construct(private ExamGenerationService $generation) {}

    public function index(Request $request): JsonResponse
    {
        // Sets contain full question content, so listing them is staff-only
        // (candidates were previously able to read the whole bank here).
        $this->authorize('viewAny', GeneratedSet::class);

        $sets = GeneratedSet::query()
            ->with('jobRole', 'generator')
            ->paginate($request->integer('per_page', 15));

        return $this->success(GeneratedSetResource::collection($sets));
    }

    public function show(GeneratedSet $set): JsonResponse
    {
        $this->authorize('view', $set);

        // GeneratedSetResource strips correct_answer/explanation - never
        // return the nested models raw.
        return $this->success(
            new GeneratedSetResource($set->load('setQuestions.question.currentVersion')),
        );
    }

    /**
     * Generate an ad-hoc N-question set for a job role from the approved
     * question pool.
     */
    public function generate(GenerateQuestionSetRequest $request): JsonResponse
    {
        $jobRole = JobRole::findOrFail($request->validated('job_role_id'));

        try {
            $set = $this->generation->generateQuestionSet(
                $jobRole,
                $request->validated('count'),
                $request->user(),
            );
        } catch (RuntimeException $e) {
            return $this->error($e->getMessage(), [], 422);
        }

        return $this->success(
            new GeneratedSetResource($set->load('setQuestions.question.currentVersion')),
            'Question set generated.',
            201,
        );
    }
}
