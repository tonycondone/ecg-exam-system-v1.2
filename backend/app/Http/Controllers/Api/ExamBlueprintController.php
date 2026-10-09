<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreExamBlueprintRequest;
use App\Http\Resources\ExamResource;
use App\Models\Exam;
use App\Models\ExamBlueprint;
use App\Services\AuditLogService;
use App\Services\ExamGenerationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

class ExamBlueprintController extends Controller
{
    public function __construct(private ExamGenerationService $generation) {}

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', ExamBlueprint::class);

        return $this->success(ExamBlueprint::query()->paginate($request->integer('per_page', 15)));
    }

    public function show(ExamBlueprint $examBlueprint): JsonResponse
    {
        $this->authorize('view', $examBlueprint);

        return $this->success($examBlueprint);
    }

    public function store(StoreExamBlueprintRequest $request): JsonResponse
    {
        $blueprint = ExamBlueprint::create($request->validated());

        AuditLogService::log($request->user(), 'exam_blueprint.created', $blueprint, null, $blueprint->toArray());

        return $this->success($blueprint, 'Exam blueprint created.', 201);
    }

    /**
     * Dry-run sufficiency check for a blueprint that has not been saved
     * yet. The SPA's blueprint builder validates the distribution before
     * enabling "save", so it cannot rely on the per-blueprint route.
     */
    public function validateNew(Request $request): JsonResponse
    {
        $this->authorize('create', ExamBlueprint::class);

        $data = $request->validate([
            'training_program_id' => ['required', 'exists:training_programs,id'],
            'directorate_id' => ['required', 'exists:directorates,id'],
            'total_questions' => ['required', 'integer', 'min:1'],
            'config' => ['required', 'array'],
            'config.subjects' => ['sometimes', 'array'],
            'config.subjects.*.subject_id' => ['required_with:config.subjects', 'exists:subjects,id'],
            'config.subjects.*.count' => ['required_with:config.subjects', 'integer', 'min:1'],
            'config.difficulty' => ['sometimes', 'array'],
            'config.difficulty.easy' => ['sometimes', 'integer', 'min:0'],
            'config.difficulty.medium' => ['sometimes', 'integer', 'min:0'],
            'config.difficulty.hard' => ['sometimes', 'integer', 'min:0'],
        ]);

        // Not persisted - this blueprint instance exists only to feed the
        // same sufficiency check the saved-blueprint route uses.
        $blueprint = new ExamBlueprint([
            'directorate_id' => $data['directorate_id'],
            'total_questions' => $data['total_questions'],
            'config' => $data['config'],
        ]);

        $result = $this->generation->validateBlueprint($blueprint, $data['training_program_id']);

        return $this->success($result);
    }

    /**
     * Dry-run check: does the approved pool satisfy this blueprint's
     * distribution for the given training program? Does not mutate state.
     */
    public function validateBlueprint(Request $request, ExamBlueprint $examBlueprint): JsonResponse
    {
        $this->authorize('view', $examBlueprint);

        $data = $request->validate([
            'training_program_id' => ['required', 'exists:training_programs,id'],
        ]);

        $result = $this->generation->validateBlueprint($examBlueprint, $data['training_program_id']);

        return $this->success($result);
    }

    public function update(Request $request, ExamBlueprint $examBlueprint): JsonResponse
    {
        $this->authorize('update', $examBlueprint);

        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'total_questions' => ['sometimes', 'integer', 'min:1'],
            'config' => ['sometimes', 'array'],
            'config.subjects' => ['sometimes', 'array'],
            'config.subjects.*.subject_id' => ['required_with:config.subjects', 'exists:subjects,id'],
            'config.subjects.*.count' => ['required_with:config.subjects', 'integer', 'min:1'],
            'config.difficulty' => ['sometimes', 'array'],
            'config.difficulty.easy' => ['sometimes', 'integer', 'min:0'],
            'config.difficulty.medium' => ['sometimes', 'integer', 'min:0'],
            'config.difficulty.hard' => ['sometimes', 'integer', 'min:0'],
        ]);

        $old = $examBlueprint->toArray();
        $examBlueprint->update($data);

        AuditLogService::log(
            $request->user(),
            'exam_blueprint.updated',
            $examBlueprint,
            $old,
            $examBlueprint->fresh()->toArray(),
        );

        return $this->success($examBlueprint, 'Exam blueprint updated.');
    }

    public function destroy(Request $request, ExamBlueprint $examBlueprint): JsonResponse
    {
        $this->authorize('delete', $examBlueprint);

        $old = $examBlueprint->toArray();
        $examBlueprint->delete();

        AuditLogService::log(
            $request->user(),
            'exam_blueprint.deleted',
            $examBlueprint,
            $old,
            null,
        );

        return $this->success(null, 'Exam blueprint deleted.');
    }

    /**
     * Materialise the blueprint into concrete exam_questions for the given
     * exam. Fails with 422 and shortfall detail if the pool is
     * insufficient.
     */
    public function generate(Request $request, ExamBlueprint $examBlueprint): JsonResponse
    {
        $this->authorize('generate', $examBlueprint);

        $data = $request->validate([
            'exam_id' => ['required', 'exists:exams,id'],
        ]);

        $exam = Exam::findOrFail($data['exam_id']);

        try {
            $exam = $this->generation->generateFromBlueprint($examBlueprint, $exam);
        } catch (RuntimeException $e) {
            return $this->error($e->getMessage(), [], 422);
        }

        return $this->success(new ExamResource($exam), 'Exam generated from blueprint.');
    }
}
