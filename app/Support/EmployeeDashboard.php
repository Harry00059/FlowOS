<?php

namespace App\Support;

use Illuminate\Support\Collection;

/**
 * Presentation helpers for the employee command-center dashboard.
 */
final class EmployeeDashboard
{
    public const STATUS_PENDING = 'Pending';

    public const STATUS_IN_PROGRESS = 'In Progress';

    public const STATUS_ON_HOLD = 'On Hold';

    public const STATUS_COMPLETED = 'Completed';

    /** @return list<string> */
    public static function parseDivisions(?string $raw): array
    {
        $codes = array_filter(array_map('trim', explode(',', (string) $raw)));
        $valid = [];
        foreach ($codes as $d) {
            $d = strtoupper(trim($d));
            if ($d !== '' && strlen($d) <= 5 && ctype_alnum($d)) {
                $valid[] = $d;
            }
        }

        return array_values(array_unique($valid));
    }

    public static function greetingSegment(): string
    {
        $h = (int) now()->format('H');

        if ($h < 12) {
            return 'morning';
        }
        if ($h < 17) {
            return 'afternoon';
        }

        return 'evening';
    }

    /**
     * @param  object{mobile?: ?string, mobile2?: ?string}  $job
     */
    public static function callHref(object $job): string
    {
        $raw = trim((string) ($job->mobile ?? $job->mobile2 ?? ''));
        $m = preg_replace('/\D/', '', $raw) ?? '';
        if (strlen($m) === 10) {
            $m = '91'.$m;
        }
        if (strlen($m) >= 10) {
            return 'tel:+'.$m;
        }

        return '';
    }

    public static function statusBadgeClasses(string $status): string
    {
        return match ($status) {
            self::STATUS_PENDING => 'bg-amber-500/15 text-amber-400 ring-amber-500/25',
            'Diagnosing' => 'bg-sky-500/15 text-sky-300 ring-sky-500/25',
            self::STATUS_IN_PROGRESS => 'bg-[var(--accent)]/15 text-[var(--accent)] ring-[var(--accent-border)]/40',
            'Ready' => 'bg-cyan-500/15 text-cyan-300 ring-cyan-500/25',
            self::STATUS_ON_HOLD => 'bg-red-500/15 text-red-400 ring-red-500/25',
            self::STATUS_COMPLETED, 'Delivered' => 'bg-emerald-500/15 text-emerald-400 ring-emerald-500/25',
            'Cancelled' => 'bg-slate-600/20 text-slate-400 ring-slate-500/25',
            default => 'bg-slate-500/15 text-[var(--muted)] ring-[var(--border)]',
        };
    }

    /**
     * Pulsing status dot (legacy: active / in-flight work).
     */
    public static function statusHasPulse(string $status): bool
    {
        return in_array($status, [self::STATUS_PENDING, self::STATUS_IN_PROGRESS], true);
    }

    /**
     * @return array{label: string, class: string}
     */
    public static function priorityCell(?string $priority): array
    {
        return match (strtolower((string) $priority)) {
            'urgent' => ['label' => '🔴 Urgent', 'class' => 'text-red-500'],
            'high' => ['label' => '🟡 High', 'class' => 'text-amber-500'],
            'low' => ['label' => 'Low', 'class' => 'text-slate-600'],
            default => ['label' => 'Normal', 'class' => 'text-slate-500'],
        };
    }

    public static function divisionBadgeClasses(?string $code): string
    {
        $c = strtoupper(trim((string) $code));

        return match ($c) {
            'GC' => 'bg-[var(--accent)]/15 text-[var(--accent)] ring-[var(--accent-border)]/35',
            'CP' => 'bg-violet-500/15 text-violet-300 ring-violet-500/25',
            'DC' => 'bg-emerald-500/15 text-emerald-300 ring-emerald-500/25',
            'AU' => 'bg-amber-500/15 text-amber-300 ring-amber-500/25',
            default => 'bg-slate-500/15 text-[var(--muted)] ring-[var(--border)]',
        };
    }

    /** @return array<string, array{label: string, svg: string}> */
    public static function noteAlertLabels(): array
    {
        return [
            'parts' => [
                'label' => 'Pending Parts',
                'svg' => '<svg class="h-3.5 w-3.5 shrink-0 opacity-90" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M14.7 6.3a1 1 0 000 1.4l1.6 1.6a1 1 0 001.4 0l3.77-3.77a6 6 0 01-7.94 7.94l-6.91 6.91a2.12 2.12 0 01-3-3l6.91-6.91a6 6 0 017.94-7.94l-3.76 3.76z"/></svg>',
            ],
            'payment' => [
                'label' => 'Payment Note',
                'svg' => '<svg class="h-3.5 w-3.5 shrink-0 opacity-90" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 000 7h5a3.5 3.5 0 010 7H6"/></svg>',
            ],
            'followup' => [
                'label' => 'Follow Ups',
                'svg' => '<svg class="h-3.5 w-3.5 shrink-0 opacity-90" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M18 8A6 6 0 006 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 01-3.46 0"/></svg>',
            ],
            'customer' => [
                'label' => 'Customer Notes',
                'svg' => '<svg class="h-3.5 w-3.5 shrink-0 opacity-90" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M20 21v-2a4 4 0 00-4-4H8a4 4 0 00-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>',
            ],
            'access' => [
                'label' => 'Access Notes',
                'svg' => '<svg class="h-3.5 w-3.5 shrink-0 opacity-90" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0110 0v4"/></svg>',
            ],
        ];
    }

    /**
     * Employee dashboard AI quick-actions payload (URLs + POST bodies) for Inertia/Vue.
     *
     * @param  array<string, mixed>  $agg
     * @param  Collection<int, object{area: string, count: int, job_numbers: list<string>}>  $jobsByArea
     * @return array<string, mixed>
     */
    public static function dashboardAiConfig(int $totalActive, array $agg, ?object $nextJob, Collection $jobsByArea): array
    {
        return [
            'urls' => [
                'tips' => ($totalActive > 0 || (int) ($agg['urgent_count'] ?? 0) > 0) ? route('employee.ai.quick-tips') : '',
                'summary' => $nextJob ? route('employee.ai.job-summary') : '',
                'suggestions' => $jobsByArea->isNotEmpty() ? route('employee.ai.suggestions') : '',
            ],
            'payloads' => [
                'tips' => [
                    'jobs_today' => $totalActive,
                    'urgent_count' => (int) ($agg['urgent_count'] ?? 0),
                    'done_today' => (int) ($agg['done_today'] ?? 0),
                    'next_job_number' => (string) ($nextJob->job_number ?? ''),
                    'next_job_customer' => (string) ($nextJob->customer_name ?? ''),
                    'next_job_service' => (string) ($nextJob->service_type ?? ''),
                ],
                'summary' => $nextJob
                    ? [
                        'job_number' => $nextJob->job_number,
                        'customer_name' => (string) ($nextJob->customer_name ?? ''),
                        'service_type' => (string) ($nextJob->service_type ?? ''),
                        'area' => (string) ($nextJob->area ?? ''),
                        'status' => (string) ($nextJob->status ?? ''),
                        'priority' => (string) ($nextJob->priority ?? 'normal'),
                    ]
                    : [],
                'suggestions' => [
                    'jobs_by_area' => $jobsByArea
                        ->map(fn ($r) => ['area' => $r->area, 'count' => $r->count, 'job_numbers' => $r->job_numbers])
                        ->values()
                        ->all(),
                ],
            ],
        ];
    }
}
