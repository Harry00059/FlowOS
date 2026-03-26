<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Auth;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\Account\ChangePasswordController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\EmployeesController;

Route::get('/login', function () {
    if (auth()->check()) {
        return redirect(AuthController::dashboardPathForRole(auth()->user()->role));
    }

    return view('auth.login');
})->name('login');

Route::post('/login', [AuthController::class, 'login']);

Route::get('/dashboard', function () {
    return redirect(AuthController::dashboardPathForRole(auth()->user()->role));
})->middleware('auth');

Route::middleware(['auth', 'idle'])->group(function () {
    Route::get('/account/change-password', [ChangePasswordController::class, 'edit'])->name('account.password.edit');
    Route::post('/account/change-password', [ChangePasswordController::class, 'update'])->name('account.password.update');
});

Route::middleware(['auth', 'idle', 'role:admin'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
    });

Route::middleware(['auth', 'idle', 'role:admin,hr'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        Route::get('/employees', [EmployeesController::class, 'index'])->name('employees.index');
        Route::post('/employees', [EmployeesController::class, 'store'])->name('employees.store');
    });

Route::middleware(['auth', 'idle', 'role:employee'])
    ->prefix('employee')
    ->name('employee.')
    ->group(function () {
        Route::get('/', function () {
            return view('employee.dashboard');
        })->name('dashboard');
    });

Route::middleware(['auth', 'idle', 'role:accountant'])
    ->prefix('accountant')
    ->name('accountant.')
    ->group(function () {
        Route::get('/', function () {
            return view('accountant.dashboard');
        })->name('dashboard');
    });

Route::middleware(['auth', 'idle', 'role:hr'])
    ->prefix('hr')
    ->name('hr.')
    ->group(function () {
        Route::get('/', function () {
            return view('hr.dashboard');
        })->name('dashboard');
    });

Route::get('/logout', function () {
    Auth::logout();

    return redirect('/login');
});
