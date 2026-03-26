<?php

namespace App\Support;

/**
 * Mirrors legacy divisionsToCalculators(): derive allowed_calculators CSV from division codes.
 *
 * Legacy hint: GC→CCTV+Invoice+Quick Bill · CP→Wedding+Quick Bill · DC→Invoice+Quick Bill
 * AU (accounts) aligns with invoicing + quick bill like DC.
 */
class DivisionCalculatorMapping
{
    /**
     * @param  list<string>  $divisionCodes  e.g. ['GC','CP']
     */
    public static function fromDivisionCodes(array $divisionCodes): string
    {
        $codes = array_map('strtoupper', array_map('trim', $divisionCodes));
        $codes = array_values(array_unique(array_filter($codes)));

        $calcs = [];
        foreach ($codes as $code) {
            foreach (self::calculatorsForDivision($code) as $c) {
                $calcs[$c] = true;
            }
        }

        $merged = array_keys($calcs);
        sort($merged);

        return implode(',', $merged);
    }

    public static function fromPostedDivisions(?array $divisions): string
    {
        $allowed = ['GC', 'CP', 'DC', 'AU'];
        $picked = [];
        foreach ($divisions ?? [] as $d) {
            $u = strtoupper(trim((string) $d));
            if (in_array($u, $allowed, true)) {
                $picked[] = $u;
            }
        }

        if ($picked === []) {
            $picked = ['GC'];
        }

        return self::fromDivisionCodes($picked);
    }

    /**
     * @return list<string>
     */
    private static function calculatorsForDivision(string $code): array
    {
        return match ($code) {
            'GC' => ['cctv', 'normal_invoice', 'quick_bill'],
            'CP' => ['other_print', 'quick_bill', 'wedding'],
            'DC' => ['normal_invoice', 'quick_bill'],
            'AU' => ['normal_invoice', 'quick_bill'],
            default => [],
        };
    }
}
