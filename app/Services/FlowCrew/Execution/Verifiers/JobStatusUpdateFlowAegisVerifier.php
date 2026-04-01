<?php

declare(strict_types=1);

namespace App\Services\FlowCrew\Execution\Verifiers;

use App\Services\FlowCrew\Execution\FlowAegisExecutionVerifierInterface;
use App\Services\FlowCrew\Execution\FlowAegisVerificationResult;
use App\Services\FlowCrew\FlowCrewContext;

/**
 * Job/order status mutations via UPDATE_STATUS (entity job or unspecified entity in job-centric channel).
 */
final class JobStatusUpdateFlowAegisVerifier implements FlowAegisExecutionVerifierInterface
{
    public function supports(FlowCrewContext $context, array $legacyIntent, ?array $postIonaNormalized): bool
    {
        if ((string) ($legacyIntent['intent'] ?? '') !== 'UPDATE_STATUS') {
            return false;
        }

        $entity = mb_strtolower(trim((string) ($legacyIntent['entity'] ?? '')));

        return $entity === '' || $entity === 'job';
    }

    public function verify(FlowCrewContext $context, array $executionResult): FlowAegisVerificationResult
    {
        $legacy = $context->legacyIntent;
        $expectedId = (int) ($legacy['entity_id'] ?? 0);
        $expectedStatus = isset($legacy['payload']['status']) ? trim((string) $legacy['payload']['status']) : '';
        $type = (string) ($executionResult['type'] ?? '');

        if ($type === 'error') {
            return new FlowAegisVerificationResult(
                false,
                'Job status update returned an error response.',
                ['job_status_execution_error'],
            );
        }

        $data = $executionResult['data'] ?? [];
        if (! is_array($data)) {
            return new FlowAegisVerificationResult(
                false,
                'Job status response missing data envelope.',
                ['job_status_missing_data'],
            );
        }

        if ($expectedId > 0) {
            $jobId = isset($data['job_id']) ? (int) $data['job_id'] : 0;
            if ($jobId !== $expectedId) {
                return new FlowAegisVerificationResult(
                    false,
                    sprintf('Expected job_id %d in response data, got %d.', $expectedId, $jobId),
                    ['job_status_entity_mismatch'],
                );
            }
        }

        if ($expectedStatus !== '' && isset($data['status'])) {
            $got = trim((string) $data['status']);
            if (mb_strtolower($got) !== mb_strtolower($expectedStatus)) {
                return new FlowAegisVerificationResult(
                    false,
                    sprintf('Status mismatch: expected %s, response has %s.', $expectedStatus, $got),
                    ['job_status_value_mismatch'],
                );
            }
        }

        return new FlowAegisVerificationResult(true, 'Job status update response aligns with intent.', []);
    }
}
