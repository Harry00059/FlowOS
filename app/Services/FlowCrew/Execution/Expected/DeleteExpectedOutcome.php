<?php

declare(strict_types=1);

namespace App\Services\FlowCrew\Execution\Expected;

use App\Services\FlowCrew\FlowCrewContext;

/**
 * Destructive FLOW_DOMAIN_ACTION shapes (aligned with {@see DeleteDomainFlowAegisVerifier}).
 */
final class DeleteExpectedOutcome implements FlowAegisExpectedOutcomeInterface
{
    public function supports(FlowCrewContext $context, array $legacyIntent, ?array $postIonaNormalized): bool
    {
        if ((string) ($legacyIntent['intent'] ?? '') !== 'FLOW_DOMAIN_ACTION') {
            return false;
        }

        $payloadAction = mb_strtolower(trim((string) ($legacyIntent['payload']['normalized_action'] ?? '')));
        $postAction = '';
        if ($postIonaNormalized !== null && isset($postIonaNormalized['normalized_action'])) {
            $postAction = mb_strtolower(trim((string) $postIonaNormalized['normalized_action']));
        }

        foreach ([$payloadAction, $postAction] as $a) {
            if ($a !== '' && preg_match('/\b(delete|remove|void|cancel_order|cancel_all|purge)\b/', $a) === 1) {
                return true;
            }
        }

        $raw = mb_strtolower($context->rawMessage);

        return preg_match('/\b(delete|remove all|cancel all|purge|void)\b/', $raw) === 1;
    }

    public function expect(FlowCrewContext $context, array $postIonaNormalized): FlowAegisExpectedOutcome
    {
        unset($postIonaNormalized);
        $id = (int) ($context->legacyIntent['entity_id'] ?? 0);

        return new FlowAegisExpectedOutcome(
            $id > 0 ? [$id] : [],
            expectedFields: [],
            allowedExtraChanges: [],
            strictMode: true,
            expectsEntityRemoval: true,
        );
    }
}
