<?php

use App\Helpers\ApiResponse;
use App\Helpers\FlowOsInternalApiResponse;
use App\Http\Middleware\CheckIdleTimeout;
use App\Http\Middleware\EnforceApprovedDevice;
use App\Http\Middleware\EnsureCctvAccess;
use App\Http\Middleware\EnsureLegacyEmployeeSession;
use App\Http\Middleware\EnsureUserHasRole;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\LogRequestTiming;
use App\Http\Middleware\MergeLegacyCsrfField;
use App\Http\Middleware\VerifyFlowOSInternalApi;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->redirectGuestsTo(fn () => route('login'));

        $middleware->web(prepend: [
            MergeLegacyCsrfField::class,
            LogRequestTiming::class,
        ]);

        $middleware->web(append: [
            EnsureLegacyEmployeeSession::class,
            HandleInertiaRequests::class,
        ]);

        $middleware->alias([
            'idle' => CheckIdleTimeout::class,
            'role' => EnsureUserHasRole::class,
            'cctv' => EnsureCctvAccess::class,
            'approved.device' => EnforceApprovedDevice::class,
            'flowos.internal-api' => VerifyFlowOSInternalApi::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(function (AuthenticationException $e, Request $request) {
            if ($request->is('api/*')) {
                return ApiResponse::error('Unauthenticated.', 401);
            }

            return null;
        });

        $exceptions->render(function (ValidationException $e, Request $request) {
            if ($request->routeIs(
                'api.flowos.v1.customers.store',
                'api.flowos.v1.jobs.store',
                'api.flowos.v1.jobs.status',
            )) {
                $msg = collect($e->errors())->flatten()->first();

                return FlowOsInternalApiResponse::error(
                    is_string($msg) && $msg !== '' ? $msg : 'Validation failed.',
                    422,
                );
            }

            if ($request->is('api/*') || $request->expectsJson()) {
                return ApiResponse::error('Validation failed', 422, ['errors' => $e->errors()]);
            }

            return null;
        });
    })->create();
