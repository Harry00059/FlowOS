<?php

declare(strict_types=1);

namespace App\Services\FlowCrew\FlowAegis\Detectors;

use App\Services\FlowCrew\FlowAegis\FlowAegisSignal;
use App\Services\FlowCrew\FlowCrewContext;
use App\Services\FlowCrew\FlowCrewTrace;
use Illuminate\Support\Facades\Schema;

final class DBEntityIntegrityFlowAegisDetector implements FlowAegisDetectorInterface
{
    public function analyze(FlowCrewContext $context, FlowCrewTrace $trace): ?FlowAegisSignal
    {
        unset($context);
        $b = $trace->flowAegisBuffer;
        if ($b === null || $b->dbSnapshotBefore === null) {
            return null;
        }

        if (! Schema::hasTable('jobs')) {
            return null;
        }

        $entity = $b->dbSnapshotBefore['entity'] ?? null;
        if (! is_array($entity)) {
            return null;
        }

        $state = $b->dbSnapshotBefore['state'] ?? null;
        if ($state !== null && is_array($state) && $state !== []) {
            return null;
        }

        return new FlowAegisSignal(
            'db_entity_missing',
            FlowAegisSignal::SEVERITY_HIGH,
            0.9,
            'Target job row is missing or unreadable before execution.',
            'pre_execution_guard',
        );
    }
}
