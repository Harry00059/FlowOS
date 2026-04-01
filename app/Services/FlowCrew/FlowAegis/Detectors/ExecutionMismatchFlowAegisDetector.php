<?php

declare(strict_types=1);

namespace App\Services\FlowCrew\FlowAegis\Detectors;

use App\Services\FlowCrew\FlowAegis\FlowAegisSignal;
use App\Services\FlowCrew\FlowCrewContext;
use App\Services\FlowCrew\FlowCrewTrace;

/**
 * Emits when verifier output indicates verification failed (runs after verifiers in FlowAegis::postExecution).
 */
final class ExecutionMismatchFlowAegisDetector implements FlowAegisDetectorInterface
{
    public function analyze(FlowCrewContext $context, FlowCrewTrace $trace): ?FlowAegisSignal
    {
        $b = $trace->flowAegisBuffer;
        if ($b === null) {
            return null;
        }

        $vr = $b->lastVerificationResult;
        if ($vr === null) {
            return null;
        }

        if (($vr['is_verified'] ?? false) === true) {
            return null;
        }

        $reason = (string) ($vr['reason'] ?? 'execution verification failed');

        return new FlowAegisSignal(
            'execution_mismatch',
            FlowAegisSignal::SEVERITY_HIGH,
            0.9,
            $reason,
            'post_execution',
        );
    }
}
