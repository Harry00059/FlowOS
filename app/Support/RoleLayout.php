<?php

namespace App\Support;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Route;

/**
 * Single shell layout + role config resolution (no per-role Blade layouts).
 */
final class RoleLayout
{
    public const SHELL = 'layouts.shell';

    public static function blade(?string $role): string
    {
        return self::SHELL;
    }

    public static function resolveRole(?Authenticatable $user): string
    {
        $role = $user && isset($user->role) ? (string) $user->role : '';

        return in_array($role, ['admin', 'employee', 'accountant', 'hr'], true) ? $role : 'employee';
    }

    /**
     * @return array<string, mixed>
     */
    public static function configForRole(string $role): array
    {
        $cfg = config("roles.{$role}");

        return is_array($cfg) && $cfg !== [] ? $cfg : config('roles.employee', []);
    }

    /**
     * Mobile nav rows with href + active for the unified shell component.
     *
     * @return list<array<string, mixed>>
     */
    public static function mobileNavItems(string $role, string $activeKey): array
    {
        $cfg = self::configForRole($role);
        $raw = $cfg['mobile_nav'] ?? [];
        $out = [];

        foreach ($raw as $row) {
            if (($row['type'] ?? 'link') === 'logout') {
                $out[] = array_merge($row, ['active' => false]);

                continue;
            }

            $routeName = $row['route'] ?? '';
            if ($routeName === '' || ! Route::has($routeName)) {
                continue;
            }

            $key = (string) ($row['key'] ?? '');
            $out[] = array_merge($row, [
                'href' => route($routeName),
                'active' => $key !== '' && $key === $activeKey,
            ]);
        }

        return $out;
    }

    /**
     * Injected as window.__FLOWOS_SHELL__ (visual / UX only; authorize in backend).
     *
     * @return array<string, mixed>
     */
    public static function clientConfig(string $role): array
    {
        $cfg = self::configForRole($role);

        return [
            'role' => $role,
            'features' => $cfg['features'] ?? [],
        ];
    }

    /**
     * Shell breadcrumb “Home” target for the signed-in role (dashboard entry).
     */
    public static function homeDashboardUrl(string $role): string
    {
        return match ($role) {
            'employee' => route('employee.dashboard'),
            'accountant' => route('accountant.dashboard'),
            'hr' => route('hr.dashboard'),
            default => route('admin.dashboard'),
        };
    }
}
