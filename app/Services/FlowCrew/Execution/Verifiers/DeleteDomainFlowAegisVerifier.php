<?php

declare(strict_types=1);

namespace App\Services\FlowCrew\Execution\Verifiers;

use App\Services\FlowCrew\Execution\FlowAegisExecutionVerifierInterface;
use App\Services\FlowCrew\Execution\FlowAegisVerificationResult;
use App\Services\FlowCrew\FlowCrewContext;

/**
 * High-priority verification for destructive FLOW_DOMAIN_ACTION shapes.
 */
final class DeleteDomainFlowAegisVerifier implements FlowAegisExecutionVerifierInterface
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

    public function verify(FlowCrewContext $context, array $executionResult): FlowAegisVerificationResult
    {
        $legacy = $context->legacyIntent;
        $expectedId = (int) ($legacy['entity_id'] ?? 0);
        $type = (string) ($executionResult['type'] ?? '');

        if ($type === 'error') {
            return new FlowAegisVerificationResult(
                false,
                'Delete-domain path returned an error response.',
                ['delete_domain_execution_error'],
            );
        }

        $data = $executionResult['data'] ?? [];
        if (! is_array($data)) {
            return new FlowAegisVerificationResult(
                false,
                'Delete-domain response missing structured data.',
                ['delete_domain_missing_data'],
            );
        }

        if ($expectedId > 0) {
            foreach (['job_id', 'entity_id', 'order_id', 'invoice_id'] as $key) {
                if (isset($data[$key]) && is_numeric($data[$key]) && (int) $data[$key] === $expectedId) {
                    return new FlowAegisVerificationResult(true, 'Delete-domain entity echoed in response.', []);
                }
            }

            return new FlowAegisVerificationResult(
                false,
                'Delete-domain execution did not echo expected entity id in response data.',
                ['delete_domain_entity_not_echoed'],
            );
        }

        return new FlowAegisVerificationResult(
            true,
            'Delete-domain action completed (no concrete entity id to verify).',
            [],
        );
    }
}
