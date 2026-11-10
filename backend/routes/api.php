<?php

use App\Http\Controllers\Api\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Api\Admin\LogController as AdminLogController;
use App\Http\Controllers\Api\Admin\OrganisationController as AdminOrganisationController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CandidateAttemptController;
use App\Http\Controllers\Api\CandidateSessionController;
use App\Http\Controllers\Api\DepartmentController;
use App\Http\Controllers\Api\DirectorateController;
use App\Http\Controllers\Api\ExamLabController;
use App\Http\Controllers\Api\PasskeyController;
use App\Http\Controllers\Api\QuestionController;
use App\Http\Controllers\Api\QuestionImportController;
use App\Http\Controllers\Api\QuestionSetController;
use App\Http\Controllers\Api\QuizCandidateController;
use App\Http\Controllers\Api\QuizController;
use App\Http\Controllers\Api\QuizReportController;
use App\Http\Controllers\Api\QuizTestDayController;
use App\Http\Controllers\Api\RoleController;
use App\Http\Controllers\Api\SubjectController;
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
| attempts, and AuthController::login additionally locks an account after
| LOGIN_MAX_ATTEMPTS consecutive failures from any IP (it-admins lift the lock
| via POST /users/{user}/unlock). Every other /api route is covered by the `api` limiter applied
| in bootstrap/app.php.
|
*/

Route::prefix('v1')->group(function () {

    // ---- Public ---------------------------------------------------------
    Route::get('/up', function () {
        return response()->json(['status' => 'ok', 'service' => 'ecg-exam-api'], 200);
    })->middleware('throttle:120,1')->withoutMiddleware([
        Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class,
    ]);

    Route::post('/login', [AuthController::class, 'login'])
        ->middleware('throttle:login')
        ->name('login');

    // Second login step (authenticator code). Public because the user is not
    // signed in yet: access is gated by the encrypted challenge_token that
    // only a correct password produces.
    Route::post('/login/two-factor/setup', [AuthController::class, 'twoFactorSetup'])
        ->middleware('throttle:two-factor');
    Route::post('/login/two-factor', [AuthController::class, 'twoFactorVerify'])
        ->middleware('throttle:two-factor');

    // Passkeys (WebAuthn) as the alternative second factor: same challenge-
    // token gating as the code flow above, no session exists until a signed
    // assertion verifies.
    Route::post('/login/passkey/options', [PasskeyController::class, 'loginOptions'])
        ->middleware('throttle:two-factor');
    Route::post('/login/passkey/verify', [PasskeyController::class, 'loginVerify'])
        ->middleware('throttle:two-factor');
    Route::post('/login/passkey/register/options', [PasskeyController::class, 'registerOptions'])
        ->middleware('throttle:two-factor');
    Route::post('/login/passkey/register/verify', [PasskeyController::class, 'registerVerify'])
        ->middleware('throttle:two-factor');

    // ---- Quiz candidates -------------------------------------------------
    // Not users: they sign in to one quiz with their email and emailed
    // access code (CandidateSessionController).
    Route::post('/candidate/sign-in', [CandidateSessionController::class, 'signIn'])
        ->middleware('throttle:candidate-sign-in');
    Route::middleware('candidate')->group(function () {
        Route::get('/candidate/session', [CandidateSessionController::class, 'show']);
        Route::post('/candidate/sign-out', [CandidateSessionController::class, 'signOut']);
        // Taking the quiz: start (or resume), the questions, save one answer.
        Route::post('/candidate/attempt', [CandidateAttemptController::class, 'start']);
        Route::get('/candidate/attempt', [CandidateAttemptController::class, 'show']);
        Route::put('/candidate/attempt/answers/{position}', [CandidateAttemptController::class, 'answer'])->whereNumber('position');
        Route::post('/candidate/attempt/submit', [CandidateAttemptController::class, 'submit']);
        Route::get('/candidate/attempt/review', [CandidateAttemptController::class, 'review']);
        Route::get('/candidate/attempt/clock', [CandidateAttemptController::class, 'clock']);
    });

    // ---- Protected (Sanctum) ---------------------------------------------
    // `active` re-checks status/lockout on every request (not just at login)
    // and ends the session/token of a deactivated or locked account.
    // These three stay reachable while the user is on a temporary password.
    Route::middleware(['auth:sanctum', 'active', 'session.current'])->group(function () {
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::get('/me', [AuthController::class, 'me']);
        Route::post('/me/password', [AuthController::class, 'changePassword']);

        // Passkey management (signed-in; reachable while replacing a
        // temporary password so an account can secure itself immediately).
        Route::get('/me/passkeys', [PasskeyController::class, 'index']);
        Route::post('/me/passkeys/options', [PasskeyController::class, 'storeOptions']);
        Route::post('/me/passkeys/verify', [PasskeyController::class, 'storeVerify']);
        Route::delete('/me/passkeys/{passkey}', [PasskeyController::class, 'destroy']);
    });

    // Everything else additionally requires the temporary password (issued
    // by an it-admin on account creation/reset) to have been replaced.
    Route::middleware(['auth:sanctum', 'active', 'session.current', 'password.changed'])->group(function () {

        // IT admin console (accounts and organisation only - no question data).
        Route::prefix('admin')->middleware('role:superadmin')->group(function () {
            Route::get('dashboard', AdminDashboardController::class);
            Route::get('activity', [AdminLogController::class, 'activity']);
            Route::get('sign-ins', [AdminLogController::class, 'signIns']);
            Route::get('organisation', [AdminOrganisationController::class, 'index']);
        });

        // Users
        Route::apiResource('users', UserController::class);
        Route::post('users/{user}/unlock', [UserController::class, 'unlock']);
        Route::post('users/{user}/reset-password', [UserController::class, 'resetPassword']);
        Route::post('users/{user}/reset-two-factor', [UserController::class, 'resetTwoFactor']);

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
        Route::apiResource('subjects', SubjectController::class);

        // Questions
        // NOTE: the literal "approval-queue" route must be declared before
        // the apiResource's `questions/{question}` wildcard, otherwise
        // Laravel would try to route-model-bind "approval-queue" as a
        // Question ID and 404/500 instead of hitting this action. Same for
        // "pipeline".
        Route::get('questions/approval-queue', [QuestionController::class, 'approvalQueue']);
        // Bulk upload from a Word document: preview (nothing saved), then import to Pending review.
        Route::get('questions/import/template', [QuestionImportController::class, 'template']);
        Route::post('questions/import/preview', [QuestionImportController::class, 'preview']);
        Route::post('questions/import', [QuestionImportController::class, 'store']);
        Route::get('questions/pipeline', [QuestionController::class, 'pipeline']);
        Route::apiResource('questions', QuestionController::class);
        Route::post('questions/{question}/archive', [QuestionController::class, 'archive']);
        Route::post('questions/{question}/restore', [QuestionController::class, 'restore']);
        Route::post('questions/{question}/submit', [QuestionController::class, 'submit']);
        Route::post('questions/{question}/approve', [QuestionController::class, 'approve']);
        Route::post('questions/{question}/reject', [QuestionController::class, 'reject']);

        // Superadmins: random sets of approved questions from the bank
        Route::get('question-sets', [QuestionSetController::class, 'index']);
        // Approved questions per difficulty for a job role: declared before {set}.
        Route::get('question-sets/available', [QuestionSetController::class, 'available']);
        Route::get('question-sets/{set}', [QuestionSetController::class, 'show']);
        Route::get('question-sets/{set}/export', [QuestionSetController::class, 'export']);
        Route::post('question-sets/generate', [QuestionSetController::class, 'generate']);

        // Exam moderators: recruitment quizzes built on a drawn question set
        Route::apiResource('quizzes', QuizController::class);
        // Candidates from an Excel list: preview (nothing saved), then add.
        Route::get('quizzes/{quiz}/candidates', [QuizCandidateController::class, 'index']);
        Route::get('quizzes/{quiz}/candidates/template', [QuizCandidateController::class, 'template']);
        Route::post('quizzes/{quiz}/candidates/preview', [QuizCandidateController::class, 'preview']);
        Route::post('quizzes/{quiz}/candidates', [QuizCandidateController::class, 'store']);
        Route::delete('quizzes/{quiz}/candidates/{invitation}', [QuizCandidateController::class, 'destroy'])->scopeBindings();
        // Access codes by email (Mailgun), made as each email is sent.
        Route::post('quizzes/{quiz}/candidates/send-codes', [QuizCandidateController::class, 'sendCodes']);
        Route::post('quizzes/{quiz}/candidates/{invitation}/resend', [QuizCandidateController::class, 'resend'])->scopeBindings();
        // Test day: extra time, reopen, a code shown on screen, a later closing time.
        Route::post('quizzes/{quiz}/candidates/{invitation}/extra-time', [QuizTestDayController::class, 'extraTime'])->scopeBindings();
        Route::post('quizzes/{quiz}/candidates/{invitation}/reopen', [QuizTestDayController::class, 'reopen'])->scopeBindings();
        Route::post('quizzes/{quiz}/candidates/{invitation}/show-code', [QuizTestDayController::class, 'showCode'])->scopeBindings();
        Route::post('quizzes/{quiz}/extra-time', [QuizTestDayController::class, 'extraTimeForAll']);
        Route::post('quizzes/{quiz}/extend', [QuizTestDayController::class, 'extend']);
        Route::post('quizzes/{quiz}/candidates/{invitation}/notes', [QuizTestDayController::class, 'addNote'])->scopeBindings();
        // Results: every candidate with their mark, as Excel.
        Route::get('quizzes/{quiz}/results/export', [QuizCandidateController::class, 'exportResults']);
        // After a sitting: attendance (Present / Absent) and the session report.
        Route::get('quizzes/{quiz}/attendance', [QuizReportController::class, 'attendance']);
        Route::get('quizzes/{quiz}/attendance/export', [QuizReportController::class, 'attendanceExport']);
        Route::get('quizzes/{quiz}/report', [QuizReportController::class, 'report']);
        // Invigilators: the exam lab's counts and anyone blocked by wrong codes.
        Route::get('exam-lab', [ExamLabController::class, 'summary']);
    });
});
