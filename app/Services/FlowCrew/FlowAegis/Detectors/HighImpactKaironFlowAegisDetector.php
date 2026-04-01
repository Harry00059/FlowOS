<?php

declare(strict_types=1);

namespace App\Services\FlowCrew\FlowAegis\Detectors;

use App\Services\FlowCrew\FlowAegis\FlowAegisSignal;
use App\Services\FlowCrew\FlowCrewContext;
use App\Services\FlowCrew\FlowCrewTrace;

/**
 * Re-evaluates destructive phrasing scoped to mutating intents at the Kairon boundary.
 */
final class HighImpactKaironFlowAegisDetector implements FlowAegisDetectorInterface
{
    public function analyze(FlowCrewContext $context, FlowCrewTrace $trace): ?FlowAegisSignal
    {
        $intent = (string) ($context->legacyIntent['intent'] ?? '');
        if (! in_array($intent, ['UPDATE_STATUS', 'PAYMENT_UPDATE', 'FLOW_DOMAIN_ACTION'], true)) {
            return null;
        }

        $raw = mb_strtolower($context->rawMessage);
        if (preg_match(
            '/\b(delete|remove all|cancel all|complete all|mark all|all pending|bulk |every (order|job)|nuke )\b/',
            $raw,
        ) !== 1) {
            return null;
        }

        return new FlowAegisSignal(
            'high_impact_action',
            FlowAegisSignal::SEVERITY_HIGH,
            0.92,
            'High-impact language combined with a mutating intent before gate decision.',
            'kairon',
        );
    }
}
