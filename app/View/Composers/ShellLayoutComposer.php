<?php

namespace App\View\Composers;

use App\Support\BrandLogo;
use App\Support\RoleLayout;
use Illuminate\View\View;

final class ShellLayoutComposer
{
    public function compose(View $view): void
    {
        $user = auth()->user();
        $role = RoleLayout::resolveRole($user);
        $roleConfig = RoleLayout::configForRole($role);

        $mobileNavActive = $view->offsetExists('mobileNavActive')
            ? (string) $view->offsetGet('mobileNavActive')
            : 'dashboard';

        $shellSidebarData = array_merge(
            $roleConfig['sidebar_defaults'] ?? [],
            $view->offsetExists('shellSidebarData') ? (array) $view->offsetGet('shellSidebarData') : []
        );

        $view->with([
            'shellRole' => $role,
            'roleConfig' => $roleConfig,
            'shellSidebar' => $roleConfig['sidebar'] ?? 'employee.partials.sidebar',
            'shellTopbar' => $roleConfig['topbar'] ?? 'employee.partials.topbar',
            'shellSidebarData' => $shellSidebarData,
            'mobileNavItems' => RoleLayout::mobileNavItems($role, $mobileNavActive),
            'shellClientConfig' => RoleLayout::clientConfig($role),
            'brandLogoUrl' => BrandLogo::publicUrl(),
        ]);
    }
}
