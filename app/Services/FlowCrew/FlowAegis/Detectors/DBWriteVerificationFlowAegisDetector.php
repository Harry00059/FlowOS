<?php

declare(strict_types=1);

namespace App\Services\FlowCrew\FlowAegis\Detectors;

use App\Services\FlowCrew\FlowAegis\FlowAegisSignal;
use App\Services\FlowCrew\FlowCrewContext;
use App\Services\FlowCrew\FlowCrewTrace;

final class DBWriteVerificationFlowAegisDetector implements FlowAegisDetectorInterface
{
    public function analyze(FlowCrewContext $context, FlowCrewTrace $trace): ?FlowAegisSignal
    {
        $legacy = $context->legacyIntent;
        if ((string) ($legacy['intent'] ?? '') !== 'UPDATE_STATUS') {
            return null;
        }

        $b = $trace->flowAegisBuffer;
        if ($b === null || $b->dbDiff === null) {
            return null;
        }

        $target = isset($legacy['payload']['status']) ? trim((string) $legacy['payload']['status']) : '';
        if ($target === '') {
            return null;
        }

        $changed = $b->dbDiff['changed'] ?? [];
        if (! is_array($changed)) {
            return null;
        }

        if (($b->dbDiff['missing'] ?? false) === true) {
            return new FlowAegisSignal(
                'db_write_mismatch',
                FlowAegisSignal::SEVERITY_HIGH,
                0.88,
                'Post-execution DB snapshot is empty; mutation may not have persisted.',
                'post_execution_guard',
            );
        }

        if (! array_key_exists('status', $changed)) {
            return new FlowAegisSignal(
                'db_write_mismatch',
                FlowAegisSignal::SEVERITY_HIGH,
                0.8,
                'Expected status column change not observed in post-execution DB diff.',
                'post_execution_guard',
            );
        }

        $newStatus = trim((string) $changed['status']);
        if (mb_strtolower($newStatus) !== mb_strtolower($target)) {
            return new FlowAegisSignal(
                'db_write_mismatch',
                FlowAegisSignal::SEVERITY_HIGH,
                0.85,
                sprintf('DB status "%s" does not match intended "%s".', $newStatus, $target),
                'post_execution_guard',
            );
        }

        return null;
    }
}
