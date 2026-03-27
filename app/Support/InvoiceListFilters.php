<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Shared WHERE clauses for invoice list + CSV/Excel export (legacy view.php parity).
 */
final class InvoiceListFilters
{
    /** @var list<string> */
    private const PAYMENT_STATUS_FILTERS = ['pending', 'partial', 'paid'];

    /** @var list<string> */
    private const DATE_PRESETS = ['today', 'week', 'month'];

    public static function applyNotDeleted(Builder $q): void
    {
        if (! Schema::hasColumn('invoices', 'is_deleted')) {
            return;
        }

        $q->where(function ($w) {
            $w->whereNull('i.is_deleted')->orWhere('i.is_deleted', 0);
        });
    }

    /**
     * @param  'employee'|'admin'|'accountant'|string  $role
     */
    public static function applyRequestFilters(Builder $q, Request $request, string $role, int $empId): void
    {
        $search = trim((string) $request->query('q', ''));
        $pstatus = self::whitelist(trim((string) $request->query('pstatus', '')), self::PAYMENT_STATUS_FILTERS, '');
        $div = trim((string) $request->query('div', ''));
        $overdue = $request->boolean('overdue');
        $datePreset = self::whitelist((string) $request->query('date', ''), self::DATE_PRESETS, '');
        $dateFrom = trim((string) $request->query('from', ''));
        $dateTo = trim((string) $request->query('to', ''));
        $filterJobId = max(0, (int) $request->query('job_id', 0));
        $filterInvoiceId = max(0, (int) $request->query('id', 0));
        $filterCustomerId = max(0, (int) $request->query('customer_id', 0));

        if ($search !== '') {
            $like = '%'.$search.'%';
            $q->where(function ($w) use ($like) {
                $added = false;
                if (Schema::hasColumn('invoices', 'invoice_number')) {
                    $w->where('i.invoice_number', 'like', $like);
                    $added = true;
                }
                if (Schema::hasTable('customers') && Schema::hasColumn('invoices', 'customer_id')) {
                    $w->{$added ? 'orWhere' : 'where'}('c.name', 'like', $like);
                    $w->orWhere('c.mobile', 'like', $like);
                    $added = true;
                }
                if (Schema::hasTable('jobs') && Schema::hasColumn('jobs', 'job_number')) {
                    $w->{$added ? 'orWhere' : 'where'}('j.job_number', 'like', $like);
                }
            });
        }

        if ($pstatus === 'pending' && Schema::hasColumn('invoices', 'payment_status')) {
            $q->where(function ($w) {
                $w->where('i.payment_status', 'pending')
                    ->orWhere('i.payment_status', 'pending_approval');
            });
        } elseif (in_array($pstatus, ['partial', 'paid'], true) && Schema::hasColumn('invoices', 'payment_status')) {
            $q->where('i.payment_status', $pstatus);
        }

        if ($filterInvoiceId > 0) {
            $q->where('i.id', $filterInvoiceId);
        }

        if ($filterCustomerId > 0 && Schema::hasColumn('invoices', 'customer_id')) {
            $q->where('i.customer_id', $filterCustomerId);
        }

        $divMap = self::divisionShortCodeToIdMap();
        if ($div !== '' && isset($divMap[$div]) && Schema::hasColumn('invoices', 'division_id')) {
            $q->where('i.division_id', $divMap[$div]);
        }

        if ($overdue && Schema::hasColumn('invoices', 'payment_status') && Schema::hasColumn('invoices', 'created_at')) {
            $q->where('i.payment_status', '!=', 'paid')
                ->whereRaw('i.created_at < DATE_SUB(CURDATE(), INTERVAL 30 DAY)');
        }

        if ($filterJobId > 0 && Schema::hasColumn('invoices', 'job_id')) {
            $q->where('i.job_id', $filterJobId);
        }

        if ($role === 'employee') {
            if (Schema::hasTable('jobs') && Schema::hasColumn('invoices', 'job_id')) {
                $q->where(function ($w) use ($empId) {
                    $w->where('i.created_by', $empId)->orWhere('j.assigned_to', $empId);
                });
            } elseif (Schema::hasColumn('invoices', 'created_by')) {
                $q->where('i.created_by', $empId);
            }
        }

        if ($datePreset === 'today' && Schema::hasColumn('invoices', 'created_at')) {
            $q->whereDate('i.created_at', now()->toDateString());
        } elseif ($datePreset === 'week' && Schema::hasColumn('invoices', 'created_at')) {
            $q->whereRaw('i.created_at >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)');
        } elseif ($datePreset === 'month' && Schema::hasColumn('invoices', 'created_at')) {
            $q->whereRaw('YEAR(i.created_at) = YEAR(CURDATE()) AND MONTH(i.created_at) = MONTH(CURDATE())');
        } elseif ($dateFrom !== '' && $dateTo !== '' && Schema::hasColumn('invoices', 'created_at')) {
            $q->whereRaw('i.created_at BETWEEN ? AND DATE_ADD(?, INTERVAL 1 DAY)', [$dateFrom, $dateTo]);
        } elseif ($dateFrom !== '' && Schema::hasColumn('invoices', 'created_at')) {
            $q->whereDate('i.created_at', '>=', $dateFrom);
        } elseif ($dateTo !== '' && Schema::hasColumn('invoices', 'created_at')) {
            $q->whereDate('i.created_at', '<=', $dateTo);
        }
    }

    /**
     * @param  list<string>  $allowed
     */
    public static function whitelist(string $value, array $allowed, string $default): string
    {
        return in_array($value, $allowed, true) ? $value : $default;
    }

    /**
     * @param  list<int>  $allowed
     */
    public static function whitelistInt(int $value, array $allowed, int $default): int
    {
        return in_array($value, $allowed, true) ? $value : $default;
    }

    /**
     * @return array<string, int>
     */
    public static function divisionShortCodeToIdMap(): array
    {
        if (! Schema::hasTable('divisions') || ! Schema::hasColumn('divisions', 'short_code')) {
            return [];
        }

        $rows = DB::table('divisions')
            ->whereNotNull('short_code')
            ->get(['id', 'short_code']);

        $map = [];
        foreach ($rows as $r) {
            $code = trim((string) $r->short_code);
            if ($code !== '') {
                $map[$code] = (int) $r->id;
            }
        }

        return $map;
    }

    public static function hasCustomerJoin(): bool
    {
        return Schema::hasTable('customers') && Schema::hasColumn('invoices', 'customer_id');
    }
}
