<?php

declare(strict_types=1);

namespace App\Services\FlowCrew\FlowAegis\Detectors;

use App\Services\FlowCrew\FlowAegis\FlowAegisSignal;
use App\Services\FlowCrew\FlowCrewContext;
use App\Services\FlowCrew\FlowCrewTrace;

/**
 * Re-checks weak legacy confidence at the Kairon boundary (Lyra-ready second opinion slot).
 */
final class LegacyConfidenceKaironFlowAegisDetector implements FlowAegisDetectorInterface
{
    private const LEGACY_LOW = 0.55;

    public function analyze(FlowCrewContext $context, FlowCrewTrace $trace): ?FlowAegisSignal
    {
        $legacyConf = isset($context->legacyIntent['confidence']) && is_numeric($context->legacyIntent['confidence'])
            ? (float) $context->legacyIntent['confidence']
            : null;

        if ($legacyConf === null || $legacyConf >= self::LEGACY_LOW) {
            return null;
        }

        return new FlowAegisSignal(
            'low_legacy_intent_confidence',
            FlowAegisSignal::SEVERITY_MEDIUM,
            max(0.2, 1.0 - $legacyConf),
            'Legacy intent confidence is below the safe band.',
            'kairon',
        );
    }
}
