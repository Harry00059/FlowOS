<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Formatting + label maps shared by invoice PDF and HTML preview.
 */
final class InvoicePresentation
{
    /** @var array<string, string> */
    public const PAYMENT_STATUS_LABELS = [
        'pending' => 'Payment Pending',
        'pending_approval' => 'Awaiting approval',
        'partial' => 'Partially Paid',
        'paid' => 'Paid',
    ];

    /** @var array<string, string> */
    public const PAYMENT_MODE_LABELS = [
        'cash' => 'Cash',
        'gpay' => 'GPay (Customer)',
        'gpay_sir' => 'GPay (Sir)',
        'credit' => 'Credit',
        'neft' => 'NEFT',
        'n_a' => 'N/A',
        'mixed' => 'Mixed',
    ];

    /** @var array<string, string> */
    public const DIV_COLORS_READABLE = [
        'GC' => '#B45309',
        'CP' => '#5B21B6',
        'DC' => '#047857',
        'AU' => '#C2410C',
    ];

    /** @var array<string, string> */
    public const DIV_COLORS = [
        'GC' => '#FFEE32',
        'CP' => '#7C3AED',
        'DC' => '#059669',
        'AU' => '#D97706',
    ];

    public static function money(float|int|string $amount): string
    {
        return '₹'.number_format((float) $amount, 2);
    }

    /**
     * Readable division accent for headers (GC yellow → amber text).
     */
    public static function divisionTextColor(?string $shortCode): string
    {
        $sc = $shortCode ?? '';
        $readable = self::DIV_COLORS_READABLE[$sc] ?? (self::DIV_COLORS[$sc] ?? '#1A56DB');
        if ((self::DIV_COLORS[$sc] ?? '') === '#FFEE32') {
            return '#B45309';
        }

        return $readable;
    }

    /**
     * @param  array<string, mixed>  $inv
     * @return array{bg: string, color: string, border: string}
     */
    public static function paymentStatusChrome(array $inv): array
    {
        $paymentStatus = (string) ($inv['payment_status'] ?? 'pending');

        return match ($paymentStatus) {
            'paid' => ['bg' => '#D1FAE5', 'color' => '#065F46', 'border' => '#6EE7B7'],
            'partial' => ['bg' => '#DBEAFE', 'color' => '#1E40AF', 'border' => '#FFEE32'],
            default => ['bg' => '#FEF3C7', 'color' => '#92400E', 'border' => '#FCD34D'],
        };
    }

    /**
     * Tailwind classes for invoice UI (no inline styles).
     *
     * @return array{statusPill: string, balanceCard: string, balanceLabel: string, balanceAmount: string}
     */
    public static function paymentStatusChromeTw(string $paymentStatus, bool $darkUi = true): array
    {
        if ($darkUi) {
            return match ($paymentStatus) {
                'paid' => [
                    'statusPill' => 'border border-emerald-500/35 bg-emerald-500/15 text-emerald-300',
                    'balanceCard' => 'border-emerald-500/40 bg-emerald-500/10',
                    'balanceLabel' => 'text-emerald-300',
                    'balanceAmount' => 'text-emerald-200',
                ],
                'partial' => [
                    'statusPill' => 'border border-sky-500/35 bg-sky-500/15 text-sky-300',
                    'balanceCard' => 'border-sky-500/40 bg-sky-500/10',
                    'balanceLabel' => 'text-sky-300',
                    'balanceAmount' => 'text-sky-200',
                ],
                default => [
                    'statusPill' => 'border border-amber-500/35 bg-amber-500/15 text-amber-300',
                    'balanceCard' => 'border-amber-500/40 bg-amber-500/10',
                    'balanceLabel' => 'text-amber-300',
                    'balanceAmount' => 'text-amber-200',
                ],
            };
        }

        return match ($paymentStatus) {
            'paid' => [
                'statusPill' => 'border border-emerald-200 bg-emerald-50 text-emerald-900',
                'balanceCard' => 'border-emerald-200 bg-emerald-50',
                'balanceLabel' => 'text-emerald-900',
                'balanceAmount' => 'text-emerald-800',
            ],
            'partial' => [
                'statusPill' => 'border border-sky-200 bg-sky-50 text-sky-900',
                'balanceCard' => 'border-sky-200 bg-sky-50',
                'balanceLabel' => 'text-sky-900',
                'balanceAmount' => 'text-sky-800',
            ],
            default => [
                'statusPill' => 'border border-amber-200 bg-amber-50 text-amber-900',
                'balanceCard' => 'border-amber-200 bg-amber-50',
                'balanceLabel' => 'text-amber-900',
                'balanceAmount' => 'text-amber-800',
            ],
        };
    }

    /**
     * Division accent for invoice headers.
     */
    public static function divisionTextTw(?string $shortCode, bool $darkUi = true): string
    {
        if ($darkUi) {
            return match ($shortCode ?? '') {
                'GC' => 'text-amber-400',
                'CP' => 'text-violet-400',
                'DC' => 'text-emerald-400',
                'AU' => 'text-orange-400',
                default => 'text-gray-400',
            };
        }

        return match ($shortCode ?? '') {
            'GC' => 'text-amber-700',
            'CP' => 'text-violet-700',
            'DC' => 'text-emerald-700',
            'AU' => 'text-orange-700',
            default => 'text-slate-600',
        };
    }
}
