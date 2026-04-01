<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CustomerController;
use App\Http\Controllers\Api\FlowApexController;
use App\Http\Controllers\Api\JobController;
use App\Http\Controllers\FlowCrewOverviewController;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

Route::get('health', function () {
    try {
        DB::connection()->getPdo();

        return response()->json([
            'status' => 'ok',
            'database' => true,
        ]);
    } catch (Throwable $e) {
        return response()->json([
            'status' => 'error',
            'database' => false,
        ], 500);
    }
})->name('api.health');

Route::prefix('v1')->group(function (): void {
    Route::post('/login', [AuthController::class, 'login'])
        ->middleware('throttle:5,1');

    Route::middleware([
        'throttle:60,1',
        EncryptCookies::class,
        AddQueuedCookiesToResponse::class,
        StartSession::class,
        'flowos.internal-api',
    ])->group(function (): void {
        Route::post('/customers', [CustomerController::class, 'store'])
            ->name('api.flowos.v1.customers.store');
        Route::post('/jobs', [JobController::class, 'store'])
            ->name('api.flowos.v1.jobs.store');
        Route::post('/jobs/{job}/status', [JobController::class, 'updateStatus'])
            ->whereNumber('job')
            ->name('api.flowos.v1.jobs.status');
    });

    Route::middleware('auth:sanctum')->group(function (): void {
        Route::get('/flowcrew/overview', [FlowCrewOverviewController::class, 'index'])
            ->name('api.flowcrew.overview');
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::post('/logout-all', [AuthController::class, 'logoutAll']);
        Route::get('/me', [AuthController::class, 'me']);
    });
});

Route::middleware('auth:sanctum')->group(function (): void {
    Route::post('/flowapex/calculate', [FlowApexController::class, 'calculate'])
        ->name('api.flowapex.calculate');
});
