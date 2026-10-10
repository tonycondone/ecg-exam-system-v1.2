<?php

use App\Http\Controllers\Api\AttemptController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CohortController;
use App\Http\Controllers\Api\DepartmentController;
use App\Http\Controllers\Api\DirectorateController;
use App\Http\Controllers\Api\ExamBlueprintController;
use App\Http\Controllers\Api\ExamController;
use App\Http\Controllers\Api\ProgramController;
use App\Http\Controllers\Api\QuestionController;
use App\Http\Controllers\Api\QuestionSetController;
use App\Http\Controllers\Api\RoleController;
use App\Http\Controllers\Api\SubjectController;
use App\Http\Controllers\Api\TopicController;
use App\Http\Controllers\Api\UserController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Everything lives under /api/v1. Only the login endpoint is public; every
| other route requires a valid Sanctum session/token. The login route uses
| the named `login` rate limiter (AppServiceProvider: keyed on email + IP,
| honouring LOGIN_THROTTLE) to slow down credential stuffing / brute force
| attempts. Every other /api route is covered by the `api` limiter applied
| in bootstrap/app.php.
|
*/

Route::prefix('v1')->group(function () {

    // ---- Public ---------------------------------------------------------
    Route::post('/login', [AuthController::class, 'login'])
        ->middleware('throttle:login')
        ->name('login');

    // ---- Protected (Sanctum) ---------------------------------------------
    Route::middleware('auth:sanctum')->group(function () {

        Route::post('/logout', [AuthController::class, 'logout']);
        Route::get('/me', [AuthController::class, 'me']);

        // Users
        Route::apiResource('users', UserController::class);

        // Directorates + nested job roles (exposed at /roles per spec)
        Route::apiResource('directorates', DirectorateController::class);
        Route::get('directorates/{directorate}/roles', [RoleController::class, 'index']);
        Route::post('directorates/{directorate}/roles', [RoleController::class, 'store']);
        Route::get('directorates/{directorate}/roles/{role}', [RoleController::class, 'show']);
        Route::put('directorates/{directorate}/roles/{role}', [RoleController::class, 'update']);
        Route::delete('directorates/{directorate}/roles/{role}', [RoleController::class, 'destroy']);

        // Departments (admin-scoped, nested under a directorate)
        Route::apiResource('departments', DepartmentController::class);

        // Taxonomy
        Route::apiResource('programs', ProgramController::class);
        Route::apiResource('subjects', SubjectController::class);
        Route::apiResource('topics', TopicController::class);

        // Questions
        // NOTE: the literal "approval-queue" route must be declared before
        // the apiResource's `questions/{question}` wildcard, otherwise
        // Laravel would try to route-model-bind "approval-queue" as a
        // Question ID and 404/500 instead of hitting this action. Same for
        // "pipeline".
        Route::get('questions/approval-queue', [QuestionController::class, 'approvalQueue']);
        Route::get('questions/pipeline', [QuestionController::class, 'pipeline']);
        Route::apiResource('questions', QuestionController::class);
        Route::post('questions/{question}/archive', [QuestionController::class, 'archive']);
        Route::post('questions/{question}/restore', [QuestionController::class, 'restore']);
        Route::post('questions/{question}/submit', [QuestionController::class, 'submit']);
        Route::post('questions/{question}/approve', [QuestionController::class, 'approve']);
        Route::post('questions/{question}/reject', [QuestionController::class, 'reject']);

        // Ad-hoc generated question sets
        Route::get('question-sets', [QuestionSetController::class, 'index']);
        Route::get('question-sets/{set}', [QuestionSetController::class, 'show']);
        Route::post('question-sets/generate', [QuestionSetController::class, 'generate']);

        // Exam blueprints
        Route::get('exam-blueprints', [ExamBlueprintController::class, 'index']);
        Route::post('exam-blueprints', [ExamBlueprintController::class, 'store']);
        Route::get('exam-blueprints/{examBlueprint}', [ExamBlueprintController::class, 'show']);
        // Unsaved-blueprint dry run: literal segment must precede the
        // {examBlueprint} wildcard for the usual binding reasons.
        Route::post('exam-blueprints/validate', [ExamBlueprintController::class, 'validateNew']);
        Route::post('exam-blueprints/{examBlueprint}/validate', [ExamBlueprintController::class, 'validateBlueprint']);
        Route::put('exam-blueprints/{examBlueprint}', [ExamBlueprintController::class, 'update']);
        Route::delete('exam-blueprints/{examBlueprint}', [ExamBlueprintController::class, 'destroy']);
        Route::post('exam-blueprints/{examBlueprint}/generate', [ExamBlueprintController::class, 'generate']);

        // Cohorts (candidate assignment for exams)
        Route::get('cohorts', [CohortController::class, 'index']);
        Route::post('cohorts', [CohortController::class, 'store']);
        Route::get('cohorts/{cohort}', [CohortController::class, 'show']);
        Route::put('cohorts/{cohort}', [CohortController::class, 'update']);
        Route::delete('cohorts/{cohort}', [CohortController::class, 'destroy']);
        Route::post('cohorts/{cohort}/users', [CohortController::class, 'attachUsers']);
        Route::delete('cohorts/{cohort}/users', [CohortController::class, 'detachUsers']);

        // Exams
        // "mine" must be declared before the `{exam}` wildcard for the
        // same reason as "approval-queue" above.
        Route::get('exams/mine', [ExamController::class, 'mine']);
        Route::get('exams', [ExamController::class, 'index']);
        Route::post('exams', [ExamController::class, 'store']);
        Route::get('exams/{exam}', [ExamController::class, 'show']);
        Route::put('exams/{exam}', [ExamController::class, 'update']);
        Route::delete('exams/{exam}', [ExamController::class, 'destroy']);
        Route::post('exams/{exam}/publish', [ExamController::class, 'publish']);
        Route::get('exams/{exam}/results', [ExamController::class, 'results']);
        Route::post('exams/{exam}/attempts/start', [AttemptController::class, 'start']);

        // Attempts (candidate exam-taking flow)
        // Literal "mine" must precede the {attempt} wildcard (route-model
        // binding would otherwise try to bind it as an attempt id).
        Route::get('attempts/mine', [AttemptController::class, 'mine']);
        Route::get('attempts/{attempt}', [AttemptController::class, 'show']);
        Route::post('attempts/{attempt}/answers', [AttemptController::class, 'submitAnswer']);
        Route::post('attempts/{attempt}/submit', [AttemptController::class, 'submit']);
        Route::get('attempts/{attempt}/result', [AttemptController::class, 'result']);
    });
});
