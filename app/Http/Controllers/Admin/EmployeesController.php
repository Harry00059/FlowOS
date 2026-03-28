<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Services\AdminEmployeesIndexService;
use App\Support\DivisionCalculatorMapping;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;

class EmployeesController extends Controller
{
    public function index(Request $request): Response
    {
        $resetRequests = $this->pendingResetRequests();
        $employees = $this->employeesWithJobStats();
        $roleCfg = $this->roleConfig();
        $currentUserId = (int) $request->user()->id;

        $resetRequestRows = array_map(
            static fn (object $rr): array => AdminEmployeesIndexService::presentResetRequestRow($rr),
            $resetRequests
        );
        $employeeCards = array_map(
            static function (object $e) use ($roleCfg, $currentUserId): array {
                $card = AdminEmployeesIndexService::presentEmployeeCard($e, $roleCfg, $currentUserId);
                $card['employee_id'] = (int) ($e->id ?? 0);
                $card['employee_name'] = (string) ($e->name ?? '');
                unset($card['employee']);

                return $card;
            },
            $employees
        );

        return Inertia::render('Admin/Employees/Index', [
            'resetRequestRows' => $resetRequestRows,
            'showResetRequestsBanner' => count($resetRequests) > 0,
            'resetBannerSubtitle' => AdminEmployeesIndexService::resetBannerSubtitle(count($resetRequests)),
            'employeesPageIntroSubtitle' => AdminEmployeesIndexService::employeesPageIntroSubtitle(count($employees)),
            'divisionCheckboxFields' => AdminEmployeesIndexService::divisionCheckboxFields(),
            'employeeCards' => $employeeCards,
            'employeesStoreUrl' => route('admin.employees.store'),
            'employeesPageCssUrl' => asset('assets/css/admin-employees.css'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $action = trim((string) $request->input('action', ''));

        return match ($action) {
            'add' => $this->handleAdd($request),
            'toggle' => $this->handleToggle($request),
            'reset_password' => $this->handleResetPassword($request),
            'edit_profile' => $this->handleEditProfile($request),
            default => back()->with('error', 'Invalid action.'),
        };
    }

    private function handleAdd(Request $request): RedirectResponse
    {
        $name = trim((string) $request->input('name', ''));
        $username = trim((string) $request->input('username', ''));
        $password = trim((string) $request->input('password', ''));
        $role = $this->whitelistRole($request->input('role'), 'employee');
        $mobileRaw = $request->input('mobile');
        $emailRaw = trim((string) $request->input('email', ''));

        $mobile = $this->normalizeMobile($mobileRaw);
        $email = $emailRaw === '' ? null : $emailRaw;

        if ($name === '' || $username === '' || $password === '') {
            return back()->with('error', 'Name, username and password are required.');
        }

        if (! $this->passwordIsStrong($password)) {
            return back()->with('error', 'Password must be at least 8 characters and contain letters plus a number or symbol.');
        }

        if ($emailRaw !== '' && ! filter_var($emailRaw, FILTER_VALIDATE_EMAIL)) {
            return back()->with('error', 'Invalid email address.');
        }

        if ($mobileRaw !== '' && $mobile === null) {
            return back()->with('error', 'Invalid mobile number (must be 10 digits).');
        }

        if (Employee::query()->where('username', $username)->exists()) {
            return back()->with('error', 'Username already exists.');
        }

        $divisionsCsv = implode(',', $request->input('add_divisions', ['GC', 'CP', 'DC', 'AU']));
        $divisionsCsv = $this->sanitizeDivisionsCsvFromString($divisionsCsv);
        $allowed = DivisionCalculatorMapping::fromPostedDivisions(explode(',', $divisionsCsv));

        try {
            $employee = Employee::query()->create([
                'name' => $name,
                'username' => $username,
                'role' => $role,
                'mobile' => $mobile,
                'email' => $email,
                'divisions' => $divisionsCsv,
                'allowed_calculators' => $allowed,
                'status' => 'active',
            ]);
            $employee->forceFill(['password' => Hash::make($password)])->save();
        } catch (\Throwable) {
            return back()->with('error', 'Could not add employee. Please try again.');
        }

        return back()->with('success', "Employee '{$name}' added successfully!");
    }

    private function handleToggle(Request $request): RedirectResponse
    {
        $eid = (int) $request->input('emp_id', 0);
        $status = $this->whitelistStatus($request->input('status'), 'inactive');

        if ($eid && $eid !== (int) $request->user()->id) {
            Employee::query()->where('id', $eid)->update(['status' => $status]);
        }

        return back()->with('success', 'Employee status updated.');
    }

    private function handleResetPassword(Request $request): RedirectResponse
    {
        $eid = (int) $request->input('emp_id', 0);
        $newPass = trim((string) $request->input('new_password', ''));

        if (! $eid || ! $this->passwordIsStrong($newPass)) {
            return back()->with('error', 'Password must be at least 8 characters and contain letters plus a number or symbol.');
        }

        Employee::query()->where('id', $eid)->update([
            'password' => Hash::make($newPass),
        ]);

        if (Schema::hasTable('password_reset_requests')) {
            DB::table('password_reset_requests')
                ->where('employee_id', $eid)
                ->where('status', 'pending')
                ->update([
                    'status' => 'resolved',
                    'resolved_at' => now(),
                    'resolved_by' => $request->user()->id,
                ]);
        }

        return back()->with('success', 'Password reset successfully.');
    }

    private function handleEditProfile(Request $request): RedirectResponse
    {
        $eid = (int) $request->input('emp_id', 0);
        $name = trim((string) $request->input('emp_name', ''));
        $mobile = $this->normalizeMobile($request->input('emp_mobile'));
        $email = trim((string) $request->input('emp_email', ''));
        $divisionsCsv = implode(',', $request->input('emp_divisions', ['GC']));
        $divisionsCsv = $this->sanitizeDivisionsCsvFromString($divisionsCsv);
        $allowed = DivisionCalculatorMapping::fromPostedDivisions(explode(',', $divisionsCsv));
        $voiceOverride = $request->boolean('voice_access_override') ? 1 : 0;

        if (! $eid) {
            return back()->with('error', 'Could not update employee profile.');
        }

        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false && $email !== '') {
            return back()->with('error', 'Invalid email address.');
        }

        if ($request->filled('emp_mobile') && $mobile === null) {
            return back()->with('error', 'Invalid mobile number (must be 10 digits).');
        }

        try {
            Employee::query()->where('id', $eid)->update([
                'name' => $name,
                'mobile' => $mobile,
                'email' => $email === '' ? null : $email,
                'divisions' => $divisionsCsv,
                'allowed_calculators' => $allowed,
                'voice_access_override' => $voiceOverride,
            ]);
        } catch (\Throwable) {
            return back()->with('error', 'Could not update employee profile. Please try again.');
        }

        return back()->with('success', 'Employee profile updated.');
    }

    /**
     * @return list<object>
     */
    private function pendingResetRequests(): array
    {
        if (! Schema::hasTable('password_reset_requests')) {
            return [];
        }

        return DB::table('password_reset_requests as prr')
            ->join('employees as e', 'e.id', '=', 'prr.employee_id')
            ->where('prr.status', 'pending')
            ->orderByDesc('prr.created_at')
            ->select([
                'prr.*',
                'e.name',
                'e.username',
            ])
            ->get()
            ->all();
    }

    /**
     * @return list<object>
     */
    private function employeesWithJobStats(): array
    {
        if (! Schema::hasTable('jobs')) {
            return Employee::query()->orderByDesc('status')->orderBy('name')->get()
                ->map(static function (Employee $e) {
                    $a = $e->toArray();
                    $a['total_jobs'] = 0;
                    $a['active_jobs'] = 0;
                    $a['done_jobs'] = 0;

                    return (object) $a;
                })->all();
        }

        $sql = <<<'SQL'
SELECT e.*,
       (SELECT COUNT(*) FROM jobs j WHERE j.assigned_to = e.id) AS total_jobs,
       (SELECT COUNT(*) FROM jobs j WHERE j.assigned_to = e.id AND j.status = 'In Progress') AS active_jobs,
       (SELECT COUNT(*) FROM jobs j WHERE j.assigned_to = e.id AND j.status IN ('Completed','Delivered')) AS done_jobs
FROM employees e
ORDER BY e.status DESC, e.name ASC
SQL;

        return DB::select($sql);
    }

    /**
     * @return array<string, array{color: string, bg: string, label: string}>
     */
    private function roleConfig(): array
    {
        return [
            'admin' => [
                'color' => '#EF4444',
                'bg' => 'rgba(239,68,68,.12)',
                'label' => 'Admin',
                'twAvatar' => 'bg-gradient-to-br from-red-500 to-rose-600',
                'twBadge' => 'border-red-500/40 bg-red-500/15 text-red-300',
            ],
            'employee' => [
                'color' => '#FFEE32',
                'bg' => 'rgba(255,238,50,.12)',
                'label' => 'Employee',
                'twAvatar' => 'bg-gradient-to-br from-yellow-400 to-amber-600',
                'twBadge' => 'border-yellow-400/40 bg-yellow-400/10 text-yellow-200',
            ],
            'accountant' => [
                'color' => '#10B981',
                'bg' => 'rgba(16,185,129,.12)',
                'label' => 'Accountant',
                'twAvatar' => 'bg-gradient-to-br from-emerald-500 to-teal-600',
                'twBadge' => 'border-emerald-500/40 bg-emerald-500/15 text-emerald-300',
            ],
            'hr' => [
                'color' => '#8B5CF6',
                'bg' => 'rgba(139,92,246,.12)',
                'label' => 'HR',
                'twAvatar' => 'bg-gradient-to-br from-violet-500 to-purple-700',
                'twBadge' => 'border-violet-500/40 bg-violet-500/15 text-violet-200',
            ],
        ];
    }

    private function whitelistRole(mixed $role, string $default): string
    {
        $r = is_string($role) ? strtolower(trim($role)) : '';

        return in_array($r, ['admin', 'employee', 'accountant', 'hr'], true) ? $r : $default;
    }

    private function whitelistStatus(mixed $status, string $default): string
    {
        $s = is_string($status) ? strtolower(trim($status)) : '';

        return in_array($s, ['active', 'inactive'], true) ? $s : $default;
    }

    private function passwordIsStrong(string $password): bool
    {
        if (strlen($password) < 8) {
            return false;
        }

        if (! preg_match('/[A-Za-z]/', $password)) {
            return false;
        }

        return (bool) preg_match('/[^A-Za-z]/', $password);
    }

    /**
     * @param  mixed  $raw
     */
    private function normalizeMobile($raw): ?string
    {
        if ($raw === null || $raw === '') {
            return null;
        }

        $d = preg_replace('/\D/', '', (string) $raw) ?? '';
        if (strlen($d) > 10) {
            $d = substr($d, -10);
        }

        if (strlen($d) !== 10) {
            return null;
        }

        return $d;
    }

    private function sanitizeDivisionsCsvFromString(string $csv): string
    {
        $allowed = ['GC', 'CP', 'DC', 'AU'];
        $parts = array_map('trim', explode(',', $csv));
        $out = [];
        foreach ($parts as $p) {
            $u = strtoupper($p);
            if (in_array($u, $allowed, true)) {
                $out[] = $u;
            }
        }

        if ($out === []) {
            return 'GC';
        }

        return implode(',', array_values(array_unique($out)));
    }
}
