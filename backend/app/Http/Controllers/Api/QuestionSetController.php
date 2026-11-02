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
use Illuminate\Validation\Rule;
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
            // The quiz form lists only the chosen job role's sets.
            ->when($request->filled('job_role_id'), fn ($q) => $q->where('job_role_id', $request->integer('job_role_id')))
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

        AuditLogService::log($request->user(), 'question_set.exported', $set, null, [
            'format' => 'docx',
            'question_count' => $set->question_count,
        ]);

        return response($docx, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'Content-Disposition' => 'attachment; filename="' . $document->fileName($set) . '"',
        ]);
    }

    /**
     * How many approved questions of each difficulty a job role (optionally
     * one subject) has, so the page can show what can be drawn.
     */
    public function available(Request $request): JsonResponse
    {
        $this->authorize('create', GeneratedSet::class);

        $data = $request->validate([
            'job_role_id' => [
                'required',
                Rule::exists('job_roles', 'id')->where('directorate_id', $request->user()->directorate_id),
            ],
            'subject_id' => [
                'nullable',
                Rule::exists('subjects', 'id')->where('job_role_id', $request->input('job_role_id')),
            ],
        ], ['job_role_id.exists' => 'Choose a job role from your directorate.']);

        return $this->success($this->sets->available(
            JobRole::findOrFail($data['job_role_id']),
            isset($data['subject_id']) ? (int) $data['subject_id'] : null,
        ));
    }

    /**
     * Draw approved questions at random: so many easy, medium and hard, for a job role.
     */
    public function generate(GenerateQuestionSetRequest $request): JsonResponse
    {
        $jobRole = JobRole::findOrFail($request->validated('job_role_id'));

        try {
            $set = $this->sets->generate(
                $jobRole,
                $request->counts(),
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
