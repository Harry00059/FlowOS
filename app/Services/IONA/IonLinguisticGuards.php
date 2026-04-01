<?php

declare(strict_types=1);

namespace App\Services\IONA;

/**
 * Deterministic raw-text guards (no core / FlowLogos dependency).
 */
final class IonLinguisticGuards
{
    /**
     * Longer phrases first; bare "not" uses word boundary to limit false positives.
     */
    public static function detectNegation(string $raw): bool
    {
        $raw = (string) $raw;
        $terms = [
            'not got',
            'didn\'t get',
            'didnt get',
            'haven\'t got',
            'havent got',
            'not received',
            'not paid',
            'no payment',
            'not',
        ];

        foreach ($terms as $term) {
            if ($term === 'not') {
                if (preg_match('/\bnot\b/i', $raw) === 1) {
                    return true;
                }

                continue;
            }
            if (stripos($raw, $term) !== false) {
                return true;
            }
        }

        return false;
    }

    public static function detectHedge(string $raw): bool
    {
        $raw = (string) $raw;
        $terms = [
            'maybe',
            'perhaps',
            'possibly',
            'probably',
            'not sure',
            'i think',
            'almost',
            'nearly',
            'around',
            'approx',
        ];

        foreach ($terms as $term) {
            if ($term === 'around') {
                if (preg_match('/\baround\b/i', $raw) === 1) {
                    return true;
                }

                continue;
            }
            if (stripos($raw, $term) !== false) {
                return true;
            }
        }

        if (preg_match('/\bthink\b/i', $raw) === 1) {
            return true;
        }

        return false;
    }

    /**
     * Mutable FlowChat intents: status, invoice, payment, domain action.
     */
    public static function isMutableContractIntent(string $intent): bool
    {
        $i = strtolower(trim($intent));

        return in_array($i, [
            'update_status',
            'status_change',
            'create_invoice',
            'invoice',
            'create_customer',
            'create_job',
            'record_payment',
            'payment',
            'payment_update',
            'action_execute',
        ], true);
    }
}
