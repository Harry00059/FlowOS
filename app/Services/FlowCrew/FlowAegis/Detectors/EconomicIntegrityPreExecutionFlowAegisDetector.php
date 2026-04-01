<?php

declare(strict_types=1);

namespace App\Services\FlowCrew\FlowAegis\Detectors;

use App\Services\FlowCrew\FlowAegis\Db\FlowAegisDbGuardSupport;
use App\Services\FlowCrew\FlowAegis\FlowAegisSignal;
use App\Services\FlowCrew\FlowCrewContext;
use App\Services\FlowCrew\FlowCrewTrace;

final class EconomicIntegrityPreExecutionFlowAegisDetector implements FlowAegisDetectorInterface
{
    public function __construct(
        private readonly FlowAegisDbGuardSupport $dbGuard,
    ) {}

    public function analyze(FlowCrewContext $context, FlowCrewTrace $trace): ?FlowAegisSignal
    {
        unset($context);
        $b = $trace->flowAegisBuffer;
        if ($b === null || $b->dbSnapshotBefore === null) {
            return null;
        }

        $state = $b->dbSnapshotBefore['state'] ?? null;
        if (! is_array($state) || $state === []) {
            return null;
        }

        $e = $this->dbGuard->extractEconomics($state);
        $marginPctThreshold = $this->dbGuard->economicMarginPercentThreshold();

        if ($e['cost'] <= 0.0 && $e['revenue'] > 0.0) {
            return new FlowAegisSignal(
                'economic_anomaly',
                FlowAegisSignal::SEVERITY_HIGH,
                0.88,
                'Recorded cost is zero while revenue is positive (pre-execution).',
                'pre_execution_guard',
            );
        }

        if ($e['revenue'] > 0.0) {
            $marginPct = ($e['margin'] / $e['revenue']) * 100.0;
            if ($marginPct > $marginPctThreshold) {
                return new FlowAegisSignal(
                    'economic_anomaly',
                    FlowAegisSignal::SEVERITY_HIGH,
                    0.82,
                    sprintf('Margin %.1f%% exceeds configured threshold %.1f%% (pre-execution).', $marginPct, $marginPctThreshold),
                    'pre_execution_guard',
                );
            }
        }

        return null;
    }
}
