<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    private const LOGIN_MAX_ATTEMPTS = 5;

    private const LOGIN_LOCKOUT_SECONDS = 300;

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
                return response()->json([
                    'ok' => false,
                    'error' => collect($e->errors())->flatten()->first() ?? 'Invalid input.',
                ], 422);
            }

            throw $e;
        }

        $username = trim($credentials['username']);
        $password = trim($credentials['password']);

        if ($username === '' || $password === '') {
            return $this->loginFailedResponse($request, 'Please enter username and password.');
        }

        $lockoutResponse = $this->loginLockoutResponse($request);
        if ($lockoutResponse) {
            return $lockoutResponse;
        }

        $user = Employee::where('username', $username)->first();

        if (! $user || $user->status !== 'active' || ! $this->passwordIsValid($password, $user->password)) {
            $this->recordFailedLoginAttempt($request);

            return $this->loginFailedResponse($request, 'Invalid username or password.');
        }

        $this->clearFailedLoginAttempts($request);

        $this->upgradeLegacyPasswordIfNeeded($user, $password);

        $trustedDevice = $request->boolean('trusted_device');

        Auth::login($user, false);

        // Do not call session()->regenerate() here — SessionGuard::login() already regenerates the session.

        $this->applyLegacyStyleSession($request, $user, $trustedDevice);
        $this->recordSuccessfulLogin($request, $user);

        $redirectPath = self::dashboardPathForRole($user->role);

        if ($this->wantsLoginJson($request)) {
            return response()->json([
                'ok' => true,
                'redirect' => $redirectPath,
            ]);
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
                return response()->json(['ok' => false, 'error' => $message]);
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

    private function applyLegacyStyleSession(Request $request, Employee $user, bool $trustedDevice): void
    {
        $pl = (string) ($user->preferred_language ?? 'en');
        if (! in_array($pl, ['en', 'ta'], true)) {
            $pl = 'en';
        }
        $divisionsCsv = $user->divisions ?? 'GC,CP,DC,AU';
        $divs = array_map('trim', array_filter(explode(',', $divisionsCsv)));
        $isAdminOrAcct = in_array($user->role, ['admin', 'accountant'], true);

        $request->session()->put([
            'employee_id' => (int) $user->id,
            'name' => $user->name,
            'username' => $user->username,
            'role' => $user->role,
            'language' => $pl,
            'divisions' => $divisionsCsv,
            'trusted_device' => $trustedDevice ? 1 : 0,
            'can_cctv' => in_array('GC', $divs) || $isAdminOrAcct,
            'can_wedding' => in_array('CP', $divs) || $isAdminOrAcct,
            'can_other_printing' => in_array('CP', $divs) || $isAdminOrAcct,
            'can_normal_invoice' => in_array('GC', $divs) || in_array('DC', $divs) || $isAdminOrAcct,
            'can_quick_bill' => in_array('GC', $divs) || in_array('CP', $divs) || in_array('DC', $divs) || $isAdminOrAcct,
            'last_activity' => time(),
        ]);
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

        if (Schema::hasTable('activity_log')) {
            try {
                DB::table('activity_log')->insert([
                    'employee_id' => $user->id,
                    'action' => 'login',
                    'module' => 'auth',
                    'record_id' => null,
                    'details' => 'User logged in',
                    'ip_address' => $request->ip(),
                    'created_at' => now(),
                ]);
            } catch (\Throwable) {
                // Table shape may differ from legacy; login still succeeds.
            }
        }
    }

    private function loginFailedResponse(Request $request, string $message)
    {
        if ($this->wantsLoginJson($request)) {
            return response()->json([
                'ok' => false,
                'error' => $message,
            ]);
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

    private function passwordIsValid(string $plain, ?string $stored): bool
    {
        $stored = trim((string) $stored);
        if ($stored === '') {
            return false;
        }

        if (Hash::check($plain, $stored)) {
            return true;
        }

        if (preg_match('/^[a-f0-9]{32}$/i', $stored) && hash_equals(strtolower($stored), md5($plain))) {
            return true;
        }

        return false;
    }

    private function upgradeLegacyPasswordIfNeeded(Employee $user, string $plain): void
    {
        $stored = (string) $user->password;

        if (str_starts_with($stored, '$2y$') || str_starts_with($stored, '$argon')) {
            if (Hash::needsRehash($stored)) {
                $user->forceFill(['password' => Hash::make($plain)])->saveQuietly();
            }

            return;
        }

        if (preg_match('/^[a-f0-9]{32}$/i', $stored)) {
            $user->forceFill(['password' => Hash::make($plain)])->saveQuietly();
        }
    }
}
