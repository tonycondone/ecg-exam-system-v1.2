<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\GenerateQuestionSetRequest;
use App\Http\Resources\GeneratedSetResource;
use App\Models\GeneratedSet;
use App\Models\JobRole;
use App\Services\AuditLogService;
use App\Services\QuestionSetDocument;
use App\Services\QuestionSetService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use RuntimeException;

/**
 * Superadmins: randomly selected sets of approved questions from their directorate's bank.
 */
class QuestionSetController extends Controller
{
    public function __construct(private QuestionSetService $sets) {}

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', GeneratedSet::class);

        $sets = GeneratedSet::query()
            ->where('directorate_id', $request->user()->directorate_id)
            ->with('jobRole', 'generator')
            ->latest('generated_at')
            ->paginate($this->perPage($request));

        return $this->success(GeneratedSetResource::collection($sets));
    }

    public function show(GeneratedSet $set): JsonResponse
    {
        $this->authorize('view', $set);

        return $this->success(new GeneratedSetResource(
            $set->load(['jobRole', 'generator', 'setQuestions.questionVersion', 'setQuestions.question.subject']),
        ));
    }

    /**
     * The set as a Word document: question paper, then the answer key on its
     * own page. Same access as viewing the set.
     */
    public function export(Request $request, GeneratedSet $set, QuestionSetDocument $document): Response
    {
        $this->authorize('view', $set);

        $docx = $document->build($set);

        AuditLogService::log($request->user(), 'question_set.exported', $set, null, ['format' => 'docx']);

        return response($docx, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'Content-Disposition' => 'attachment; filename="' . $document->fileName($set) . '"',
        ]);
    }

    /**
     * Draw N approved questions at random for a job role (optionally one subject).
     */
    public function generate(GenerateQuestionSetRequest $request): JsonResponse
    {
        $jobRole = JobRole::findOrFail($request->validated('job_role_id'));

        try {
            $set = $this->sets->generate(
                $jobRole,
                (int) $request->validated('count'),
                $request->user(),
                $request->validated('subject_id') ? (int) $request->validated('subject_id') : null,
            );
        } catch (RuntimeException $e) {
            return $this->error($e->getMessage(), [], 422);
        }

        return $this->success(
            new GeneratedSetResource($set->load(['jobRole', 'generator', 'setQuestions.questionVersion', 'setQuestions.question.subject'])),
            'Question set drawn.',
            201,
        );
    }
}
