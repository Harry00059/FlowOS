<?php

declare(strict_types=1);

namespace App\Services\Flow;

use App\Support\Flow\StatusIntentNormalizer;

/**
 * Converts ACTION_EXECUTE (+ normalized_action, no status) into UPDATE_STATUS payloads
 * so FlowConductor + KaironGate can route and approve domain actions safely.
 */
final class ActionExecutionStrategy
{
    /**
     * @param  array<string, mixed>  $normalized
     * @return array<string, mixed>
     */
    public static function transform(array $normalized): array
    {
        $out = $normalized;
        if (! array_key_exists('action_transformed', $out)) {
            $out['action_transformed'] = false;
        }

        $intent = strtolower(trim((string) ($out['intent'] ?? '')));
        if (in_array($intent, ['update_status', 'status_change', 'payment_update', 'payment', 'record_payment'], true)) {
            return $out;
        }

        if ($intent !== 'action_execute') {
            return $out;
        }

        $statusRaw = $out['status'] ?? null;
        if (is_string($statusRaw) && trim($statusRaw) !== '') {
            return $out;
        }

        $action = $out['normalized_action'] ?? null;
        if (! is_string($action) || trim($action) === '') {
            return $out;
        }

        $actionKey = strtoupper(trim($action));

        [$systemStatus, $canonical] = match ($actionKey) {
            'PRINT', 'REPRINT', 'XEROX', 'SCAN', 'BIND',
            'INSTALL_CCTV', 'SERVICE_CCTV', 'REPAIR_LAPTOP' => [
                'In Progress',
                StatusIntentNormalizer::CANONICAL_IN_PROGRESS,
            ],
            'FAULTY_PRINT' => [
                'Designing',
                StatusIntentNormalizer::CANONICAL_DESIGNING,
            ],
            default => [
                'In Progress',
                StatusIntentNormalizer::CANONICAL_IN_PROGRESS,
            ],
        };

        $out['intent'] = 'update_status';
        $out['status'] = $systemStatus;
        $out['normalized_status'] = $canonical;
        $out['action_transformed'] = true;

        return $out;
    }
}
