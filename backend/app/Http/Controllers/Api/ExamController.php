<?php

namespace App\Http\Controllers\Api;

use App\Enums\ExamStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\ExamResource;
use App\Models\Exam;
use App\Services\AuditLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ExamController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = Exam::query()->withCount('examQuestions');

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        $exams = $query->paginate($request->integer('per_page', 15));

        return $this->success(ExamResource::collection($exams));
    }

    /**
     * Published exams visible to the logged-in candidate.
     *
     * A candidate sees exams that are published AND either unassigned (no
     * cohort — program-wide exams open to everyone) or assigned to a
     * cohort they belong to (via the `cohort_user` pivot). Staff roles
     * hitting this endpoint get all published exams.
     */
    public function mine(Request $request): JsonResponse
    {
        $user = $request->user();

        if (! $user->isCandidate()) {
            $query = Exam::query()
                ->withCount('examQuestions')
                ->where('status', ExamStatus::Published)
                ->orderByDesc('scheduled_at');

            return $this->success(ExamResource::collection($query->get()));
        }

        $exams = Exam::query()
            ->withCount('examQuestions')
            ->where('status', ExamStatus::Published)
            ->where(function ($query) use ($user) {
                $query->whereNull('cohort_id')
                    ->orWhereIn('cohort_id', $user->cohorts()->select('cohorts.id'));
            })
            ->orderByDesc('scheduled_at')
            ->get();

        return $this->success(ExamResource::collection($exams));
    }

    public function show(Exam $exam): JsonResponse
    {
        // Was previously missing entirely: ExamPolicy::view existed but was
        // never invoked, so any candidate could read any exam's detail (with
        // its question composition) via the wildcard route.
        $this->authorize('view', $exam);

        return $this->success(new ExamResource($exam->load('examQuestions')));
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', Exam::class);

        $data = $request->validate([
            'training_program_id' => ['required', 'exists:training_programs,id'],
            'cohort_id' => ['nullable', 'exists:cohorts,id'],
            'name' => ['required', 'string', 'max:255'],
            'duration_minutes' => ['required', 'integer', 'min:1'],
            'pass_mark' => ['required', 'integer', 'min:0'],
            'scheduled_at' => ['nullable', 'date'],
        ]);

        $data['created_by'] = $request->user()->id;
        $data['status'] = ExamStatus::Draft;

        $exam = Exam::create($data);

        AuditLogService::log($request->user(), 'exam.created', $exam, null, $exam->toArray());

        return $this->success(new ExamResource($exam), 'Exam created.', 201);
    }

    /**
     * Transition a draft exam to published, making it visible to
     * candidates. Requires at least one exam_question to be set.
     */
    public function publish(Request $request, Exam $exam): JsonResponse
    {
        $this->authorize('publish', $exam);

        if ($exam->examQuestions()->count() === 0) {
            return $this->error('Cannot publish an exam with no questions.', [], 422);
        }

        $old = $exam->toArray();
        $exam->update(['status' => ExamStatus::Published]);

        AuditLogService::log($request->user(), 'exam.published', $exam, $old, $exam->toArray());

        return $this->success(new ExamResource($exam), 'Exam published.');
    }

    /**
     * Aggregate results across all attempts for this exam: pass/fail
     * counts, average score, etc.
     */
    public function update(Request $request, Exam $exam): JsonResponse
    {
        $this->authorize('update', $exam);

        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'training_program_id' => ['sometimes', 'exists:training_programs,id'],
            'duration_minutes' => ['sometimes', 'integer', 'min:1'],
            'pass_mark' => ['sometimes', 'integer', 'min:0'],
            'scheduled_at' => ['sometimes', 'date'],
            'cohort_id' => ['sometimes', 'exists:cohorts,id'],
        ]);

        $old = $exam->toArray();
        $exam->update($data);

        AuditLogService::log($request->user(), 'exam.updated', $exam, $old, $exam->fresh()->toArray());

        return $this->success(new ExamResource($exam), 'Exam updated.');
    }

    public function destroy(Request $request, Exam $exam): JsonResponse
    {
        $this->authorize('delete', $exam);

        $old = $exam->toArray();
        $exam->delete();

        AuditLogService::log($request->user(), 'exam.deleted', $exam, $old, null);

        return $this->success(null, 'Exam deleted.');
    }

    public function results(Exam $exam): JsonResponse
    {
        $this->authorize('viewResults', $exam);

        $attempts = $exam->attempts()->where('status', 'graded')->get();

        $summary = [
            'total_attempts' => $attempts->count(),
            'passed' => $attempts->where('result', 'pass')->count(),
            'failed' => $attempts->where('result', 'fail')->count(),
            'average_score' => round((float) $attempts->avg('score'), 2),
            'average_percentage' => round((float) $attempts->avg('percentage'), 2),
        ];

        return $this->success([
            'exam' => new ExamResource($exam),
            'summary' => $summary,
            'attempts' => $attempts->values(),
        ]);
    }
}
