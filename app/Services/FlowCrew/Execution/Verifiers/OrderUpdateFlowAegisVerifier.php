<?php

declare(strict_types=1);

namespace App\Services\FlowCrew\Execution\Verifiers;

use App\Services\FlowCrew\Execution\FlowAegisExecutionVerifierInterface;
use App\Services\FlowCrew\Execution\FlowAegisVerificationResult;
use App\Services\FlowCrew\FlowCrewContext;

/**
 * Order-shaped UPDATE_STATUS (entity explicitly "order").
 */
final class OrderUpdateFlowAegisVerifier implements FlowAegisExecutionVerifierInterface
{
    public function supports(FlowCrewContext $context, array $legacyIntent, ?array $postIonaNormalized): bool
    {
        if ((string) ($legacyIntent['intent'] ?? '') !== 'UPDATE_STATUS') {
            return false;
        }

        return mb_strtolower(trim((string) ($legacyIntent['entity'] ?? ''))) === 'order';
    }

    public function verify(FlowCrewContext $context, array $executionResult): FlowAegisVerificationResult
    {
        $legacy = $context->legacyIntent;
        $expectedId = (int) ($legacy['entity_id'] ?? 0);
        $type = (string) ($executionResult['type'] ?? '');

        if ($type === 'error') {
            return new FlowAegisVerificationResult(
                false,
                'Order update returned an error response.',
                ['order_update_execution_error'],
            );
        }

        $data = $executionResult['data'] ?? [];
        if (! is_array($data)) {
            return new FlowAegisVerificationResult(
                false,
                'Order update response missing data envelope.',
                ['order_update_missing_data'],
            );
        }

        if ($expectedId <= 0) {
            return new FlowAegisVerificationResult(
                true,
                'Order update completed (no entity id to verify).',
                [],
            );
        }

        $orderId = 0;
        if (isset($data['order_id']) && is_numeric($data['order_id'])) {
            $orderId = (int) $data['order_id'];
        } elseif (isset($data['job_id']) && is_numeric($data['job_id'])) {
            $orderId = (int) $data['job_id'];
        }

        if ($orderId !== $expectedId) {
            return new FlowAegisVerificationResult(
                false,
                sprintf('Expected order/job id %d in response data, got %d.', $expectedId, $orderId),
                ['order_entity_mismatch'],
            );
        }

        if (isset($legacy['payload']['status'], $data['status'])) {
            $exp = trim((string) $legacy['payload']['status']);
            $got = trim((string) $data['status']);
            if ($exp !== '' && mb_strtolower($exp) !== mb_strtolower($got)) {
                return new FlowAegisVerificationResult(
                    false,
                    'Order status field mismatch between intent and response.',
                    ['order_status_value_mismatch'],
                );
            }
        }

        return new FlowAegisVerificationResult(true, 'Order update response aligns with intent.', []);
    }
}
