<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\AuthController;
use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\PasswordResetRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Employee requests a manual password reset; admin resolves via employees UI / DB.
 */
class ForgotPasswordController extends Controller
{
    public function create(Request $request): Response|RedirectResponse
    {
        if (Auth::check()) {
            return redirect()->to(AuthController::dashboardPathForRole(Auth::user()->role));
        }

        return Inertia::render('Auth/ForgotPassword', [
            'identifier' => old('identifier', ''),
            'loginUrl' => route('login'),
            'storeUrl' => route('password.request.store'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        if (Auth::check()) {
            return redirect()->to(AuthController::dashboardPathForRole(Auth::user()->role));
        }

        $validated = $request->validate([
            'identifier' => ['required', 'string', 'min:2', 'max:500'],
        ]);

        $identifier = trim($validated['identifier']);
        $like = '%'.$identifier.'%';

        $employee = Employee::query()
            ->where('status', 'active')
            ->where(function ($q) use ($identifier, $like): void {
                $q->where('name', 'like', $like)
                    ->orWhere('username', $identifier)
                    ->orWhere('email', 'like', $like)
                    ->orWhereRaw('COALESCE(mobile, phone) LIKE ?', [$like]);
            })
            ->first();

        if ($employee === null) {
            return back()
                ->withInput()
                ->withErrors([
                    'identifier' => 'No active account found with that information. Please check and try again.',
                ]);
        }

        PasswordResetRequest::query()->create([
            'employee_id' => $employee->id,
            'identifier_used' => mb_substr($identifier, 0, 100),
            'ip_address' => $request->ip(),
            'status' => 'pending',
        ]);

        return redirect()
            ->route('password.request')
            ->with('forgot_password_success', $employee->name);
    }
}
