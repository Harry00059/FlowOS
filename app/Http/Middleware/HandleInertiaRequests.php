<?php

namespace App\Http\Middleware;

use App\Support\InertiaShellNav;
use App\Support\RoleLayout;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    /**
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();
        $role = $user && isset($user->role) ? (string) $user->role : 'employee';
        $role = in_array($role, ['admin', 'employee', 'accountant', 'hr'], true) ? $role : 'employee';
        $cfg = RoleLayout::clientConfig($role);

        return array_merge(parent::share($request), [
            'shellNav' => InertiaShellNav::forRequest($request),
            'shellNavAi' => InertiaShellNav::aiItemsForRequest($request),
            'mobileNavItems' => $user
                ? RoleLayout::mobileNavItems($role, InertiaShellNav::mobileNavActiveKey($request))
                : [],
            'csrf_token' => csrf_token(),
            'auth' => [
                'user' => $user ? [
                    'id' => $user->id,
                    'name' => (string) ($user->name ?? ''),
                    'role' => $role,
                ] : null,
            ],
            'flash' => [
                'success' => $request->session()->get('success'),
                'error' => $request->session()->get('error'),
                'status' => $request->session()->get('status'),
                'forgot_password_success' => $request->session()->get('forgot_password_success'),
                'crm_flash' => $request->session()->get('crm_flash'),
                'new_customer_id' => $request->session()->get('new_customer_id'),
            ],
            'flowos' => [
                'role' => $role,
                'features' => $cfg['features'] ?? [],
                'flowchatEnabled' => (bool) config('flowchat.enabled', false),
                'commandSearchUrl' => route('command.search'),
                'uiPreferencesUrl' => $user ? route('internal.ui-preferences') : null,
                'logoutUrl' => route('logout'),
                'homeUrl' => $user ? RoleLayout::homeDashboardUrl($role) : url('/'),
                'brandTitle' => 'SST Ventures OS',
                /** Sidebar quick actions (PrimeVue-style dock). */
                'accountUrl' => $user ? route('account.password.edit') : null,
                /** Sidebar Chat quick action: jobs for admin/employee, home hub for accountant/HR. */
                'jobsIndexUrl' => $user ? match ($role) {
                    'admin' => route('admin.jobs.index'),
                    'employee' => route('employee.jobs.index'),
                    'accountant' => route('accountant.dashboard'),
                    'hr' => route('hr.dashboard'),
                    default => null,
                } : null,
                /** Top bar “Today” / hub jump — not duplicated in sidebar dock. */
                'topBarTodayUrl' => $user ? match ($role) {
                    'admin' => route('admin.approve-day'),
                    'employee' => route('employee.dashboard'),
                    'accountant' => route('accountant.dashboard'),
                    'hr' => route('hr.dashboard'),
                    default => null,
                } : null,
            ],
        ]);
    }
}
