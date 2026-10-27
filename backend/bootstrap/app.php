<?php

use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\EnsureCandidateSession;
use App\Http\Middleware\EnsurePasswordIsChanged;
use App\Http\Middleware\EnsureSessionIsCurrent;
use App\Http\Middleware\RoleMiddleware;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        api: __DIR__ . '/../routes/api.php',
        commands: __DIR__ . '/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // Enables Sanctum's SPA stateful (cookie-based) authentication for
        // first-party frontends while still allowing bearer tokens for
        // mobile/third-party clients hitting the same /api/v1 routes.
        $middleware->statefulApi();

        // Applies the `api` rate limiter (registered in AppServiceProvider)
        // to every /api route. Without this the limiter was defined but never
        // wired up, so nothing outside /login was throttled at all.
        $middleware->throttleApi('api');

        // Global security headers (OWASP A05) on every outgoing response.
        $middleware->append(SecurityHeaders::class);

        // Trusted proxies are configured in AppServiceProvider::boot()
        // (TrustProxies::at()), not here: this callback runs while the
        // container is still resolving the kernel, before the config
        // repository is bound, so config()/env() cannot be consulted safely.
        // See AppServiceProvider for the TRUSTED_PROXIES handling.

        $middleware->alias([
            'role' => RoleMiddleware::class,
            'active' => EnsureAccountIsActive::class,
            'password.changed' => EnsurePasswordIsChanged::class,
            'session.current' => EnsureSessionIsCurrent::class,
            'candidate' => EnsureCandidateSession::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // Normalise all API error responses into the standard envelope:
        // {"success": false, "message": "...", "errors": {...}}
        $exceptions->render(function (ValidationException $e, Request $request) {
            if ($request->is('api/*')) {
                return response()->json([
                    'success' => false,
                    'message' => $e->getMessage(),
                    'errors' => $e->errors(),
                ], 422);
            }
        });

        $exceptions->render(function (AuthenticationException $e, Request $request) {
            if ($request->is('api/*')) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthenticated.',
                    'errors' => [],
                ], 401);
            }
        });

        // 403/404 are handled off HttpException rather than
        // AuthorizationException/ModelNotFoundException: Handler::prepareException()
        // converts those into HttpException subclasses *before* render callbacks
        // are consulted, so callbacks type-hinted on the original exceptions
        // never fire and API clients would get Laravel's bare {message} body
        // instead of the standard envelope.
        $exceptions->render(function (HttpException $e, Request $request) {
            if (! $request->is('api/*') || ! in_array($e->getStatusCode(), [403, 404], true)) {
                return null;
            }

            $message = match (true) {
                $e->getPrevious() instanceof ModelNotFoundException => 'Resource not found.',
                $e->getStatusCode() === 404 => $e->getMessage() ?: 'Resource not found.',
                default => $e->getMessage() ?: 'This action is unauthorized.',
            };

            return response()->json([
                'success' => false,
                'message' => $message,
                'errors' => [],
            ], $e->getStatusCode());
        });
    })->create();
