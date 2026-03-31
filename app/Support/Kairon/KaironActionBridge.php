<?php

declare(strict_types=1);

namespace App\Support\Kairon;

use App\Support\Flow\StatusIntentNormalizer;

/** Maps action-only normalized payloads to update_status + gate-safe status labels before Kairon. */
final class KaironActionBridge
{
    /**
     * @param  array<string, mixed>  $normalized
     * @return array<string, mixed>
     */
    public static function mapActionToCommand(array $normalized): array
    {
        $out = $normalized;

        $intent = strtolower(trim((string) ($out['intent'] ?? '')));
        if (in_array($intent, ['record_payment', 'payment_update', 'payment', 'create_invoice', 'invoice'], true)) {
            $out['action_mapped'] = false;

            return $out;
        }

        $statusRaw = $out['status'] ?? null;
        if (is_string($statusRaw) && trim($statusRaw) !== '') {
            $out['action_mapped'] = array_key_exists('action_mapped', $out)
                ? (bool) $out['action_mapped']
                : false;

            return $out;
        }

        $action = $out['normalized_action'] ?? null;
        if (! is_string($action) || trim($action) === '') {
            $out['action_mapped'] = false;

            return $out;
        }

        $actionKey = strtoupper(trim($action));

        [$systemStatus, $canonical] = match ($actionKey) {
            'PRINT', 'REPRINT' => ['Printing', StatusIntentNormalizer::CANONICAL_PRINTING],
            'FAULTY_PRINT' => ['Designing', StatusIntentNormalizer::CANONICAL_DESIGNING],
            'XEROX', 'SCAN', 'BIND', 'INSTALL_CCTV', 'SERVICE_CCTV', 'REPAIR_LAPTOP' => [
                'In Progress',
                StatusIntentNormalizer::CANONICAL_IN_PROGRESS,
            ],
            default => [
                'In Progress',
                StatusIntentNormalizer::CANONICAL_IN_PROGRESS,
            ],
        };

        $out['status'] = $systemStatus;
        $out['normalized_status'] = $canonical;

        if (! in_array($intent, ['update_status', 'status_change'], true)) {
            $out['intent'] = 'update_status';
        }

        $out['action_mapped'] = true;

        return $out;
    }
}
