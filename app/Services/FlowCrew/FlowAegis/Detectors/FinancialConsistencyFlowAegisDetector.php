<?php

declare(strict_types=1);

namespace App\Services\FlowCrew\FlowAegis\Detectors;

use App\Services\FlowCrew\FlowAegis\Db\FlowAegisDbGuardSupport;
use App\Services\FlowCrew\FlowAegis\FlowAegisSignal;
use App\Services\FlowCrew\FlowCrewContext;
use App\Services\FlowCrew\FlowCrewTrace;

final class FinancialConsistencyFlowAegisDetector implements FlowAegisDetectorInterface
{
    private const EPSILON = 0.02;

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
        $expectedMargin = $e['revenue'] - $e['cost'];
        if (abs($expectedMargin - $e['margin']) > self::EPSILON && ($e['revenue'] > 0.0 || $e['cost'] > 0.0)) {
            return new FlowAegisSignal(
                'financial_inconsistency',
                FlowAegisSignal::SEVERITY_MEDIUM,
                0.65,
                sprintf(
                    'Margin field (%.2f) does not match revenue−cost (%.2f).',
                    $e['margin'],
                    $expectedMargin,
                ),
                'post_execution_guard',
            );
        }

        return null;
    }
}
