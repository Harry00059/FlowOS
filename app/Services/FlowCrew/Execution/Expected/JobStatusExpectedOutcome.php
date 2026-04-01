<?php

declare(strict_types=1);

namespace App\Services\FlowCrew\Execution\Expected;

use App\Services\FlowCrew\FlowCrewContext;

/**
 * UPDATE_STATUS for job-centric entity (empty entity or "job").
 */
final class JobStatusExpectedOutcome implements FlowAegisExpectedOutcomeInterface
{
    public function supports(FlowCrewContext $context, array $legacyIntent, ?array $postIonaNormalized): bool
    {
        unset($context, $postIonaNormalized);
        if ((string) ($legacyIntent['intent'] ?? '') !== 'UPDATE_STATUS') {
            return false;
        }

        $entity = mb_strtolower(trim((string) ($legacyIntent['entity'] ?? '')));

        return $entity === '' || $entity === 'job';
    }

    public function expect(FlowCrewContext $context, array $postIonaNormalized): FlowAegisExpectedOutcome
    {
        $legacy = $context->legacyIntent;
        $id = (int) ($legacy['entity_id'] ?? 0);
        $status = self::resolveTargetStatus($postIonaNormalized, $legacy);

        $fields = [];
        if ($status !== null && $status !== '') {
            $fields['status'] = $status;
        }

        return new FlowAegisExpectedOutcome(
            $id > 0 ? [$id] : [],
            $fields,
            allowedExtraChanges: ['updated_at'],
            strictMode: false,
        );
    }

    /**
     * @param  array<string, mixed>  $postIonaNormalized
     * @param  array{intent:string,entity:string,entity_id:int|null,payload:array<string,mixed>,confidence:float}  $legacy
     */
    private static function resolveTargetStatus(array $postIonaNormalized, array $legacy): ?string
    {
        foreach ([
            $postIonaNormalized['normalized_status'] ?? null,
            $postIonaNormalized['status'] ?? null,
            $legacy['payload']['status'] ?? null,
        ] as $candidate) {
            if (is_string($candidate) && trim($candidate) !== '') {
                return trim($candidate);
            }
        }

        return null;
    }
}
