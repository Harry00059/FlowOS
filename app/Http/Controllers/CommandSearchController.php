<?php

namespace App\Http\Controllers;

use App\Helpers\ApiResponse;
use App\Support\AccountantSidebarNav;
use App\Support\AdminSidebarNav;
use App\Support\EmployeeSidebarNav;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class CommandSearchController extends Controller
{
    private const LIMIT_JOBS = 6;

    private const LIMIT_CUSTOMERS = 6;

    private const LIMIT_ACTIONS = 12;

    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();
        if ($user === null) {
            return ApiResponse::error('Unauthenticated.', 401, ['suggestions' => []]);
        }

        $q = trim((string) $request->query('q', ''));
        $role = (string) ($user->role ?? 'employee');
        $userId = (int) $user->id;

        $suggestions = [];

        $actions = $this->quickActions($role);
        $actionMatches = $this->filterActions($actions, $q);

        foreach (array_slice($actionMatches, 0, self::LIMIT_ACTIONS) as $a) {
            $suggestions[] = $this->wrapAction($a);
        }

        if ($q !== '' && mb_strlen($q) >= 1) {
            if ($role !== 'accountant' && Schema::hasTable('jobs')) {
                foreach ($this->searchJobs($q, $role, $userId) as $row) {
                    $suggestions[] = $row;
                }
            }
            if (Schema::hasTable('customers')) {
                foreach ($this->searchCustomers($q) as $row) {
                    $suggestions[] = $row;
                }
            }
        }

        $context = trim((string) $request->query('context', ''));

        return ApiResponse::success([
            'suggestions' => $suggestions,
            'context_suggestions' => $this->contextualGhostSuggestions($context, $role),
        ]);
    }

    /**
     * Lightweight “ghost” actions for the command palette based on current path.
     *
     * @return list<array{type: string, label: string, url: string, icon: string}>
     */
    private function contextualGhostSuggestions(string $contextPath, string $role): array
    {
        if ($contextPath === '' || ! str_starts_with($contextPath, '/')) {
            return [];
        }

        $path = $contextPath;
        $out = [];

        if (str_contains($path, '/employee/jobs') && $role === 'employee') {
            $out[] = [
                'type' => 'context',
                'label' => 'New job',
                'url' => route('employee.jobs.create'),
                'icon' => '✨',
            ];
        }

        if (str_contains($path, '/invoices') && in_array($role, ['admin', 'employee', 'accountant'], true)) {
            $out[] = [
                'type' => 'context',
                'label' => 'New invoice',
                'url' => $role === 'employee' ? route('invoices.create') : route('invoices.create'),
                'icon' => '🧾',
            ];
        }

        if (str_contains($path, '/admin/jobs') && $role === 'admin') {
            $out[] = [
                'type' => 'context',
                'label' => 'All jobs',
                'url' => route('admin.jobs.index'),
                'icon' => '📋',
            ];
        }

        return $out;
    }

    /**
     * @return list<array{label: string, url: string, icon: string}>
     */
    private function quickActions(string $role): array
    {
        $items = match ($role) {
            'admin' => AdminSidebarNav::items(),
            'accountant' => AccountantSidebarNav::items(),
            default => EmployeeSidebarNav::items(),
        };

        $out = [];
        foreach ($items as $item) {
            $out[] = [
                'label' => $item['label'],
                'url' => $item['href'],
                'icon' => $this->iconEmoji((string) ($item['icon'] ?? '')),
            ];
        }

        return $out;
    }

    /**
     * @param  list<array{label: string, url: string, icon: string}>  $actions
     * @return list<array{label: string, url: string, icon: string}>
     */
    private function filterActions(array $actions, string $q): array
    {
        if ($q === '') {
            return $actions;
        }

        $needle = mb_strtolower($q);
        $out = [];
        foreach ($actions as $a) {
            if (mb_strpos(mb_strtolower($a['label']), $needle) !== false) {
                $out[] = $a;
            }
        }

        return $out;
    }

    private function iconEmoji(string $key): string
    {
        return match ($key) {
            'dashboard' => '📊',
            'jobs' => '📋',
            'customers' => '👥',
            'invoices' => '🧾',
            'approve' => '✅',
            'checklist' => '✓',
            'employees' => '👤',
            'key' => '🔑',
            'reports' => '📈',
            'expenses' => '💳',
            'settings' => '⚙️',
            default => '•',
        };
    }

    /**
     * @param  array{label: string, url: string, icon: string}  $a
     * @return array{type: string, label: string, url: string, icon: string}
     */
    private function wrapAction(array $a): array
    {
        return [
            'type' => 'action',
            'label' => $a['label'],
            'url' => $a['url'],
            'icon' => $a['icon'],
        ];
    }

    /**
     * @return list<array{type: string, label: string, url: string, icon: string}>
     */
    private function searchJobs(string $q, string $role, int $userId): array
    {
        $like = '%'.$q.'%';

        $base = DB::table('jobs as j')
            ->leftJoin('customers as c', 'c.id', '=', 'j.customer_id')
            ->where(function ($w) use ($like): void {
                $w->where('j.job_number', 'like', $like)
                    ->orWhere('c.name', 'like', $like);
                if (Schema::hasColumn('jobs', 'service_type')) {
                    $w->orWhere('j.service_type', 'like', $like);
                }
                if (Schema::hasColumn('jobs', 'description')) {
                    $w->orWhere('j.description', 'like', $like);
                }
            });

        if ($role === 'employee') {
            $base->where(function ($w) use ($userId): void {
                $w->where('j.assigned_to', $userId)->orWhere('j.created_by', $userId);
            });
        }

        $rows = $base
            ->orderByDesc('j.id')
            ->limit(self::LIMIT_JOBS)
            ->select(['j.id', 'j.job_number', 'c.name as customer_name'])
            ->get();

        $out = [];
        foreach ($rows as $r) {
            $num = (string) ($r->job_number ?? '#'.$r->id);
            $cust = (string) ($r->customer_name ?? '');
            $label = $cust !== '' ? $num.' · '.$cust : $num;
            $out[] = [
                'type' => 'job',
                'label' => $label,
                'url' => route('employee.jobs.show', ['job' => (int) $r->id]),
                'icon' => '📋',
            ];
        }

        return $out;
    }

    /**
     * @return list<array{type: string, label: string, url: string, icon: string}>
     */
    private function searchCustomers(string $q): array
    {
        if (mb_strlen($q) < 2) {
            return [];
        }

        $like = '%'.$q.'%';

        $searchable = array_values(array_filter(
            ['name', 'mobile', 'mobile2', 'area'],
            static fn (string $column): bool => Schema::hasColumn('customers', $column)
        ));

        if ($searchable === []) {
            return [];
        }

        $base = DB::table('customers');

        if (Schema::hasColumn('customers', 'status')) {
            $base->where('status', 'active');
        }

        $base->where(function ($w) use ($like, $searchable): void {
            foreach ($searchable as $i => $column) {
                if ($i === 0) {
                    $w->where($column, 'like', $like);
                } else {
                    $w->orWhere($column, 'like', $like);
                }
            }
        });

        $select = ['id'];
        foreach (['name', 'mobile', 'area'] as $column) {
            if (Schema::hasColumn('customers', $column)) {
                $select[] = $column;
            }
        }

        $rows = $base
            ->orderByDesc('id')
            ->limit(self::LIMIT_CUSTOMERS)
            ->get($select);

        $out = [];
        foreach ($rows as $r) {
            $name = (string) ($r->name ?? '');
            $mobile = (string) ($r->mobile ?? '');
            $area = (string) ($r->area ?? '');
            $sub = array_filter([$area, $mobile], static fn (string $s): bool => $s !== '');
            $label = $name.(count($sub) > 0 ? ' · '.implode(' · ', $sub) : '');
            $out[] = [
                'type' => 'customer',
                'label' => $label,
                'url' => route('crm.customers.show', ['customer' => (int) $r->id]),
                'icon' => '👤',
            ];
        }

        return $out;
    }
}
