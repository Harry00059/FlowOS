<?php

namespace App\Support;

/**
 * Division chips / badges for the shared customer directory (admin · employee · accountant).
 */
final class CustomerDirectory
{
    /**
     * SST display order: Greenchip → Cards & Printers → Digital Copier → Automation.
     */
    public const ALLOWED_DIV_CODES = ['GC', 'CP', 'DC', 'AU'];

    /**
     * Compare two division short codes for stable sorting (dashboards, pulses, etc.).
     */
    public static function compareDivisionShortCodes(string $a, string $b): int
    {
        $rank = array_flip(self::ALLOWED_DIV_CODES);
        $ua = strtoupper(trim($a));
        $ub = strtoupper(trim($b));
        $ra = $rank[$ua] ?? 99;
        $rb = $rank[$ub] ?? 99;
        if ($ra !== $rb) {
            return $ra <=> $rb;
        }

        return $ua <=> $ub;
    }

    /**
     * @param  list<array<string, mixed>>  $rows  each must include `short_code` (and optional `id` for tie-break)
     * @return list<array<string, mixed>>
     */
    public static function sortRowsByDivisionShortCode(array $rows): array
    {
        usort($rows, function (array $x, array $y) {
            $cmp = self::compareDivisionShortCodes(
                (string) ($x['short_code'] ?? ''),
                (string) ($y['short_code'] ?? '')
            );
            if ($cmp !== 0) {
                return $cmp;
            }

            return ((int) ($x['id'] ?? 0)) <=> ((int) ($y['id'] ?? 0));
        });

        return $rows;
    }

    /** @var list<string> */
    public const SORTS = ['name', 'jobs', 'created'];

    /** Stat-card filters (directory KPI deep-links). */
    public const FOCUS = ['active', 'new_month'];

    /**
     * Marketing labels + accent colors (aligned with admin jobs / legacy shell).
     *
     * @return array<string, array{label: string, chip: string, badge: string}>
     */
    public static function divisionPresentation(): array
    {
        return [
            'GC' => [
                'label' => 'SST Greenchip Solutions',
                'chip' => 'border-[var(--accent-border)] bg-[var(--accent)]/10 text-[var(--accent)] ring-1 ring-[var(--accent-border)]/35',
                'badge' => 'bg-[var(--accent)]/15 text-[var(--accent)] ring-[var(--accent-border)]/40',
            ],
            'CP' => [
                'label' => 'SST Cards & Printers',
                'chip' => 'border-violet-500/40 bg-violet-500/10 text-violet-200 ring-1 ring-violet-500/25',
                'badge' => 'bg-violet-500/15 text-violet-200 ring-violet-500/25',
            ],
            'DC' => [
                'label' => 'Digital Copier Centre',
                'chip' => 'border-emerald-500/40 bg-emerald-500/10 text-emerald-200 ring-1 ring-emerald-500/25',
                'badge' => 'bg-emerald-500/15 text-emerald-200 ring-emerald-500/25',
            ],
            'AU' => [
                'label' => 'Automation',
                'chip' => 'border-amber-500/40 bg-amber-500/10 text-amber-200 ring-1 ring-amber-500/25',
                'badge' => 'bg-amber-500/15 text-amber-200 ring-amber-500/25',
            ],
        ];
    }

    public static function chipInactiveClasses(): string
    {
        return 'border-[var(--border)] bg-[var(--surface)] text-[var(--muted)] hover:border-[var(--accent-border)] hover:text-[var(--accent)]';
    }

    /**
     * Preferred SST-facing label for a division code; falls back to DB name or code.
     */
    public static function displayLabelForShortCode(string $shortCode, ?string $databaseName = null): string
    {
        $u = strtoupper(trim($shortCode));
        $pres = self::divisionPresentation();

        if (isset($pres[$u]['label'])) {
            return $pres[$u]['label'];
        }

        return $databaseName !== null && $databaseName !== '' ? $databaseName : $shortCode;
    }
}
