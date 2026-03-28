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
            ],
            'flowos' => [
                'role' => $role,
                'features' => $cfg['features'] ?? [],
                'commandSearchUrl' => route('command.search'),
                'uiPreferencesUrl' => $user ? route('internal.ui-preferences') : null,
                'logoutUrl' => route('logout'),
                'homeUrl' => $user ? RoleLayout::homeDashboardUrl($role) : url('/'),
                'brandTitle' => 'SST Ventures OS',
            ],
        ]);
    }
}
