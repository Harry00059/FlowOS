<?php

declare(strict_types=1);

namespace App\Services\FlowCrew\FlowAegis\Detectors;

use App\Services\CpJobViewService;
use App\Services\FlowCrew\FlowAegis\FlowAegisSignal;
use App\Services\FlowCrew\FlowCrewContext;
use App\Services\FlowCrew\FlowCrewTrace;

/**
 * Aligns with {@see CpJobViewService::WORKFLOW} ordering (single source of truth duplicated to avoid coupling).
 */
final class DBStateTransitionFlowAegisDetector implements FlowAegisDetectorInterface
{
    /** @var list<string> */
    private const WORKFLOW = ['Pending', 'In Progress', 'Ready', 'Completed', 'Delivered'];

    public function analyze(FlowCrewContext $context, FlowCrewTrace $trace): ?FlowAegisSignal
    {
        $legacy = $context->legacyIntent;
        if ((string) ($legacy['intent'] ?? '') !== 'UPDATE_STATUS') {
            return null;
        }

        $b = $trace->flowAegisBuffer;
        if ($b === null || $b->dbSnapshotBefore === null) {
            return null;
        }

        $state = $b->dbSnapshotBefore['state'] ?? null;
        if (! is_array($state)) {
            return null;
        }

        $current = isset($state['status']) ? trim((string) $state['status']) : '';
        $target = isset($legacy['payload']['status']) ? trim((string) $legacy['payload']['status']) : '';
        if ($current === '' || $target === '') {
            return null;
        }

        $fromIdx = array_search($current, self::WORKFLOW, true);
        $toIdx = array_search($target, self::WORKFLOW, true);
        if ($fromIdx === false || $toIdx === false) {
            return new FlowAegisSignal(
                'db_invalid_transition',
                FlowAegisSignal::SEVERITY_MEDIUM,
                0.65,
                sprintf('Status "%s" → "%s" is outside the known workflow set.', $current, $target),
                'pre_execution_guard',
            );
        }

        if ($toIdx < $fromIdx) {
            return new FlowAegisSignal(
                'db_invalid_transition',
                FlowAegisSignal::SEVERITY_HIGH,
                0.85,
                sprintf('Backward status transition is disallowed: %s → %s.', $current, $target),
                'pre_execution_guard',
            );
        }

        if ($toIdx > $fromIdx + 1) {
            return new FlowAegisSignal(
                'db_invalid_transition',
                FlowAegisSignal::SEVERITY_MEDIUM,
                0.6,
                sprintf('Status skips a workflow step: %s → %s.', $current, $target),
                'pre_execution_guard',
            );
        }

        return null;
    }
}
