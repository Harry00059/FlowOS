<?php

declare(strict_types=1);

namespace App\Services\FlowCrew\FlowAegis\Detectors;

use App\Services\FlowCrew\FlowAegis\Db\FlowAegisDbGuardSupport;
use App\Services\FlowCrew\FlowAegis\FlowAegisSignal;
use App\Services\FlowCrew\FlowAegisBuffer;
use App\Services\FlowCrew\FlowCrewContext;
use App\Services\FlowCrew\FlowCrewTrace;

final class EconomicIntegrityPostExecutionFlowAegisDetector implements FlowAegisDetectorInterface
{
    public function __construct(
        private readonly FlowAegisDbGuardSupport $dbGuard,
    ) {}

    public function analyze(FlowCrewContext $context, FlowCrewTrace $trace): ?FlowAegisSignal
    {
        unset($context);
        $b = $trace->flowAegisBuffer;
        if ($b === null || $b->dbSnapshotAfter === null) {
            return null;
        }

        $state = $b->dbSnapshotAfter['state'] ?? null;
        if (! is_array($state) || $state === []) {
            return null;
        }

        $e = $this->dbGuard->extractEconomics($state);
        $marginPctThreshold = $this->dbGuard->economicMarginPercentThreshold();

        $hadPre = $this->hadPreExecutionEconomic($b);

        if ($e['cost'] <= 0.0 && $e['revenue'] > 0.0) {
            return new FlowAegisSignal(
                'economic_anomaly',
                FlowAegisSignal::SEVERITY_HIGH,
                $hadPre ? 0.95 : 0.88,
                'Economic anomaly persists after execution (zero cost with positive revenue).',
                'post_execution_guard',
            );
        }

        if ($e['revenue'] > 0.0) {
            $marginPct = ($e['margin'] / $e['revenue']) * 100.0;
            if ($marginPct > $marginPctThreshold) {
                return new FlowAegisSignal(
                    'economic_anomaly',
                    FlowAegisSignal::SEVERITY_HIGH,
                    $hadPre ? 0.93 : 0.82,
                    sprintf(
                        'Margin %.1f%% still exceeds threshold %.1f%% after execution.',
                        $marginPct,
                        $marginPctThreshold,
                    ),
                    'post_execution_guard',
                );
            }
        }

        return null;
    }

    private function hadPreExecutionEconomic(FlowAegisBuffer $b): bool
    {
        foreach ($b->signals as $s) {
            if ($s->type === 'economic_anomaly' && $s->phase === 'pre_execution_guard') {
                return true;
            }
        }

        return false;
    }
}
