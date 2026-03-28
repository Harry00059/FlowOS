<?php

namespace App\Providers;

use App\Models\UserUiPreference;
use App\Policies\InvoiceListRowPolicy;
use App\Policies\UserUiPreferencePolicy;
use App\Support\AdminGreeting;
use App\Support\BrandLogo;
use App\Support\RoleLayout;
use App\View\Composers\BreadcrumbComposer;
use App\View\Composers\FlowosStyledFormComposer;
use App\View\Composers\ShellLayoutComposer;
use Illuminate\Auth\SessionGuard;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\View\View as ViewInstance;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::policy(UserUiPreference::class, UserUiPreferencePolicy::class);

        Gate::define('invoice-list-edit-row', [InvoiceListRowPolicy::class, 'editRow']);
        Gate::define('invoice-list-delete-row', [InvoiceListRowPolicy::class, 'deleteRow']);
        Gate::define('invoice-list-pay-row', [InvoiceListRowPolicy::class, 'payRow']);

        Paginator::defaultView('vendor.pagination.flowos');
        Paginator::defaultSimpleView('vendor.pagination.simple-flowos');

        $this->registerLegacyValidatorConstants();

        $this->app->booted(function (): void {
            $guard = Auth::guard('web');
            if ($guard instanceof SessionGuard) {
                $days = max(1, (int) config('auth.remember_days', 30));
                $guard->setRememberDuration($days * 24 * 60);
            }

            $tz = config('flow.db_session_timezone');
            if (! is_string($tz) || $tz === '') {
                return;
            }
            try {
                $conn = DB::connection();
                if (! in_array($conn->getDriverName(), ['mysql', 'mariadb'], true)) {
                    return;
                }
                $conn->statement('SET time_zone = ?', [$tz]);
            } catch (\Throwable) {
                //
            }
        });

        View::composer('layouts.shell', ShellLayoutComposer::class);
        View::composer('layouts.shell-invoice', ShellLayoutComposer::class);
        View::composer('admin.partials.breadcrumb', BreadcrumbComposer::class);
        View::composer('partials.flowos-styled-form', FlowosStyledFormComposer::class);

        View::composer([
            'admin.partials.sidebar',
            'employee.partials.sidebar',
            'accountant.partials.sidebar',
            'hr.partials.sidebar',
        ], function (ViewInstance $view): void {
            $view->with('brandLogoUrl', BrandLogo::publicUrl());
        });

        $roleShellViews = [
            'invoices.index',
            'invoices.show',
            'invoices.create',
            'invoices.cp.create',
            'invoices.quick-bill',
            'invoices.quick-print',
            'crm.customers.show',
            'customers.directory',
            'cctv-quotations.index',
            'cctv-quotations.create',
            'cctv-quotations.show',
            'account.change-password',
        ];

        View::composer($roleShellViews, function (ViewInstance $view): void {
            if (auth()->check()) {
                $view->with('layout', RoleLayout::SHELL);
            }
        });

        View::composer('*', function (ViewInstance $view): void {
            $name = $view->name();
            if (! is_string($name)) {
                return;
            }
            if (! str_starts_with($name, 'admin.')
                && ! str_starts_with($name, 'employee.')
                && ! str_starts_with($name, 'crm.')) {
                return;
            }
            $view->with('greetingPeriod', AdminGreeting::period());
        });
    }

    /**
     * Legacy PHP defines from config/validators.php (SITE_TYPES, MAX_CUSTOMER_NAME, …).
     */
    private function registerLegacyValidatorConstants(): void
    {
        if (! defined('SITE_TYPES')) {
            define('SITE_TYPES', config('customers.site_types'));
        }
        if (! defined('CUSTOMER_STATUSES')) {
            define('CUSTOMER_STATUSES', config('customers.statuses'));
        }
        if (! defined('ROLES')) {
            define('ROLES', config('customers.roles'));
        }
        if (! defined('MAX_CUSTOMER_NAME')) {
            define('MAX_CUSTOMER_NAME', (int) config('customers.max.name'));
        }
        if (! defined('MAX_CUSTOMER_AREA')) {
            define('MAX_CUSTOMER_AREA', (int) config('customers.max.area'));
        }
        if (! defined('MAX_CUSTOMER_EMAIL')) {
            define('MAX_CUSTOMER_EMAIL', (int) config('customers.max.email'));
        }
        if (! defined('MAX_CUSTOMER_ADDRESS')) {
            define('MAX_CUSTOMER_ADDRESS', (int) config('customers.max.address'));
        }
    }
}
