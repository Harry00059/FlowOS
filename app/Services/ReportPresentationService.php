<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Presentation-only data for admin reports (no SQL). Keeps Blade free of math and URL building.
 */
final class ReportPresentationService
{
    /** @var array<string, string> */
    private const DIV_CHIP_TW = [
        'GC' => 'border-yellow-400/50 bg-yellow-400/10 text-yellow-300',
        'CP' => 'border-violet-500/50 bg-violet-500/10 text-violet-300',
        'DC' => 'border-emerald-500/50 bg-emerald-500/10 text-emerald-300',
        'AU' => 'border-amber-500/50 bg-amber-500/10 text-amber-300',
    ];

    /** @var array<string, string> */
    private const DIV_LABEL_TW = [
        'GC' => 'text-yellow-400',
        'CP' => 'text-violet-400',
        'DC' => 'text-emerald-400',
        'AU' => 'text-amber-400',
    ];

    /**
     * @param  array<int, string>  $divMap
     * @param  list<object>  $divs
     * @param  list<object>  $payModes
     * @param  list<object>  $jobTypes
     * @param  list<object>  $trend
     * @param  array<string, string>  $divColors
     * @param  array<string, string>  $payColors
     * @param  array<string, string>  $pmLabels
     * @return array<string, mixed>
     */
    public static function buildViewExtras(
        string $filterPeriod,
        int $filterDiv,
        string $dateFrom,
        string $dateTo,
        array $divMap,
        array $divs,
        array $payModes,
        array $jobTypes,
        array $trend,
        array $divColors,
        array $payColors,
        array $pmLabels,
        object $ms,
    ): array {
        $qBase = ['period' => $filterPeriod];
        if ($filterDiv > 0) {
            $qBase['div'] = $filterDiv;
        }
        if ($filterPeriod === 'custom') {
            $qBase['from'] = $dateFrom;
            $qBase['to'] = $dateTo;
        }

        $periodUrls = [
            'today' => route('admin.reports.index', array_merge($qBase, ['period' => 'today'])),
            'week' => route('admin.reports.index', array_merge($qBase, ['period' => 'week'])),
            'month' => route('admin.reports.index', array_merge($qBase, ['period' => 'month'])),
            'custom' => route('admin.reports.index', array_merge($qBase, ['period' => 'custom', 'from' => $dateFrom, 'to' => $dateTo])),
        ];

        $qd = $qBase;
        unset($qd['div']);
        $divisionUrls = [
            'all' => route('admin.reports.index', $qd),
            'by_id' => [],
        ];
        foreach ($divMap as $id => $code) {
            $divisionUrls['by_id'][(int) $id] = route('admin.reports.index', array_merge($qBase, ['div' => (int) $id]));
        }

        $totalRev = array_sum(array_map(static fn ($d): float => (float) ($d->revenue ?? 0), $divs)) ?: 1.0;
        $divisionsWithPct = [];
        foreach ($divs as $d) {
            $code = (string) ($d->short_code ?? '');
            $rev = (float) ($d->revenue ?? 0);
            $pct = $totalRev > 0 ? ($rev / $totalRev * 100) : 0.0;
            $divisionsWithPct[] = [
                'short_code' => $code,
                'jobs' => $d->jobs ?? 0,
                'revenue_money' => self::money($rev),
                'bar_width' => min(100, $pct),
                'color' => $divColors[$code] ?? '#6B7280',
                'label_class' => self::DIV_LABEL_TW[$code] ?? 'text-gray-400',
            ];
        }

        $maxPay = max(array_map(static fn ($p): float => (float) ($p->total ?? 0), $payModes) ?: [1.0]);
        $paymentModesWithPct = [];
        foreach ($payModes as $pm) {
            $mode = (string) ($pm->payment_mode ?? '');
            $tot = (float) ($pm->total ?? 0);
            $pct = $maxPay > 0 ? ($tot / $maxPay * 100) : 0.0;
            $paymentModesWithPct[] = [
                'label' => $pmLabels[$mode] ?? ucfirst($mode),
                'total_money' => self::money($tot),
                'bar_width' => min(100, $pct),
                'color' => $payColors[$mode] ?? '#6B7280',
            ];
        }

        $maxJt = max(array_map(static fn ($jt): float => (float) ($jt->revenue ?? 0), $jobTypes) ?: [1.0]);
        $jobTypesWithPct = [];
        foreach ($jobTypes as $jt) {
            $rev = (float) ($jt->revenue ?? 0);
            $pct = $maxJt > 0 ? ($rev / $maxJt * 100) : 0.0;
            $jobTypesWithPct[] = [
                'service_type' => (string) ($jt->service_type ?? ''),
                'cnt' => $jt->cnt ?? 0,
                'revenue_money' => self::money($rev),
                'bar_width' => min(100, $pct),
            ];
        }

        $trendRows = [];
        foreach ($trend as $t) {
            $tp = $t->margin_pct ?? null;
            $tpShow = ($tp !== null && $tp !== '' && is_numeric($tp)) ? (float) $tp : null;
            $trendRows[] = [
                'label' => (string) ($t->label ?? ''),
                'jobs' => $t->jobs ?? 0,
                'revenue_money' => self::money((float) ($t->revenue ?? 0)),
                'cost_money' => self::money((float) ($t->cost ?? 0)),
                'margin_money' => self::money((float) ($t->margin ?? 0)),
                'margin_pct_cell' => $tpShow !== null ? ((string) $tpShow).'%' : '—',
                'cancelled' => (int) ($t->cancelled ?? 0),
            ];
        }

        $totalRevenue = (float) ($ms->total_revenue ?? 0);
        $totalMargin = (float) ($ms->total_margin ?? 0);
        $grossMarginPctRev = $totalRevenue > 0
            ? round(($totalMargin / $totalRevenue) * 100, 1)
            : 0.0;

        return [
            'money' => static fn ($n): string => '₹'.number_format((float) ($n ?? 0), 0),
            'reportDivChipTw' => self::DIV_CHIP_TW,
            'reportDivLabelTw' => self::DIV_LABEL_TW,
            'reportPeriodUrls' => $periodUrls,
            'reportDivisionUrls' => $divisionUrls,
            'divisionsWithPct' => $divisionsWithPct,
            'paymentModesWithPct' => $paymentModesWithPct,
            'jobTypesWithPct' => $jobTypesWithPct,
            'trendRows' => $trendRows,
            'grossMarginPctRev' => $grossMarginPctRev,
        ];
    }

    private static function money(float $n): string
    {
        return '₹'.number_format($n, 0);
    }
}
