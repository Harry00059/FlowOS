<?php

namespace App\Http\Controllers;

use App\Helpers\ApiResponse;
use App\Jobs\RecordActivityLogJob;
use App\Models\Employee;
use App\Services\EmployeeAuthService;
use App\Services\Lyra\LyraWorkforceRecorder;
use App\Services\Security\LoginRiskService;
use App\Support\LegacyEmployeeSession;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    private const LOGIN_MAX_ATTEMPTS = 5;

    private const LOGIN_LOCKOUT_SECONDS = 300;

    public function __construct(
        private readonly EmployeeAuthService $employeeAuth,
        private readonly LoginRiskService $loginRiskService,
        private readonly LyraWorkforceRecorder $lyraWorkforce,
    ) {}

    /**
     * Post-login path by role (legacy: admin/dash.php, employee/dash.php, …).
     */
    public static function dashboardPathForRole(string $role): string
    {
        return match ($role) {
            'admin' => '/admin',
            'employee' => '/employee',
            'accountant' => '/accountant',
            'hr' => '/hr',
            default => '/employee',
        };
    }

    public function login(Request $request)
    {
        try {
            $credentials = $request->validate([
                'username' => ['required', 'string'],
                'password' => ['required', 'string'],
            ]);
        } catch (ValidationException $e) {
            if ($this->wantsLoginJson($request)) {
                return ApiResponse::error('Validation failed', 422, ['errors' => $e->errors()]);
            }

            throw $e;
        }

        $username = trim($credentials['username']);
        $password = (string) $credentials['password'];

        if ($username === '' || $password === '') {
            return $this->loginFailedResponse($request, 'Please enter username and password.');
        }

        $lockoutResponse = $this->loginLockoutResponse($request);
        if ($lockoutResponse) {
            return $lockoutResponse;
        }

        [$user, $reason] = $this->employeeAuth->authenticate($username, $password);

        if (! $user instanceof Employee) {
            $this->recordFailedLoginAttempt($request);

            $message = $reason === 'inactive'
                ? 'This account is not active.'
                : 'Invalid username or password.';

            return $this->loginFailedResponse($request, $message);
        }

        $this->clearFailedLoginAttempts($request);

        $trustedDevice = $request->boolean('trusted_device');
        $riskPolicyError = $this->loginRiskService->enforceLoginPolicy($user, $request, $trustedDevice);
        if (is_string($riskPolicyError)) {
            return $this->loginFailedResponse($request, $riskPolicyError);
        }

        $remember = $request->has('remember_me');

        Auth::login($user, $remember);

        LegacyEmployeeSession::apply($request, $user, $trustedDevice);
        $this->recordSuccessfulLogin($request, $user);

        $redirectPath = self::dashboardPathForRole($user->role);

        if ($this->wantsLoginJson($request)) {
            return ApiResponse::success(
                ['redirect' => $redirectPath],
                'Signed in successfully.'
            );
        }

        return redirect($redirectPath);
    }

    private function loginLockoutResponse(Request $request)
    {
        $attempts = (int) $request->session()->get('login_attempts', 0);
        $lockoutAt = (int) $request->session()->get('login_lockout_time', 0);

        if ($attempts < self::LOGIN_MAX_ATTEMPTS) {
            return null;
        }

        $wait = self::LOGIN_LOCKOUT_SECONDS - (time() - $lockoutAt);
        if ($wait > 0) {
            $minutes = max(1, (int) ceil($wait / 60));
            $message = 'Too many failed attempts. Try again in '.$minutes.' minute(s).';

            if ($this->wantsLoginJson($request)) {
                return ApiResponse::error($message, 429, ['retry_after_seconds' => $wait]);
            }

            return back()->with('error', $message)->onlyInput('username');
        }

        $this->clearFailedLoginAttempts($request);

        return null;
    }

    private function recordFailedLoginAttempt(Request $request): void
    {
        $request->session()->put('login_attempts', (int) $request->session()->get('login_attempts', 0) + 1);
        $request->session()->put('login_lockout_time', time());
    }

    private function clearFailedLoginAttempts(Request $request): void
    {
        $request->session()->forget(['login_attempts', 'login_lockout_time']);
    }

    private function recordSuccessfulLogin(Request $request, Employee $user): void
    {
        if (Schema::hasColumn('employees', 'last_login')) {
            try {
                DB::table('employees')->where('id', $user->id)->update(['last_login' => now()]);
            } catch (\Throwable) {
                //
            }
        }

        try {
            $this->lyraWorkforce->recordEmployeeLogin($user);
        } catch (\Throwable) {
            //
        }

        if (Schema::hasTable('activity_log')) {
            try {
                RecordActivityLogJob::dispatch([
                    'employee_id' => $user->id,
                    'action' => 'login',
                    'module' => 'auth',
                    'record_id' => null,
                    'details' => 'User logged in',
                    'ip_address' => $request->ip(),
                ]);
            } catch (\Throwable) {
                //
            }
        }
    }

    private function loginFailedResponse(Request $request, string $message)
    {
        if ($this->wantsLoginJson($request)) {
            return ApiResponse::error($message, 401);
        }

        return back()->with('error', $message)->onlyInput('username');
    }

    /**
     * Login UI uses fetch + FormData field ajax=1; treat as JSON API even if X-Requested-With is stripped.
     */
    private function wantsLoginJson(Request $request): bool
    {
        return $request->ajax()
            || $request->wantsJson()
            || $request->boolean('ajax');
    }
}
