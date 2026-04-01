<?php

declare(strict_types=1);

namespace App\Services\FlowCrew\FlowAegis\Detectors;

use App\Services\FlowCrew\FlowAegis\FlowAegisSignal;
use App\Services\FlowCrew\FlowCrewContext;
use App\Services\FlowCrew\FlowCrewTrace;

final class HighImpactPreIntentFlowAegisDetector implements FlowAegisDetectorInterface
{
    public function analyze(FlowCrewContext $context, FlowCrewTrace $trace): ?FlowAegisSignal
    {
        $raw = mb_strtolower($context->rawMessage);
        if (! $this->isHighImpact($raw)) {
            return null;
        }

        return new FlowAegisSignal(
            'high_impact_action',
            FlowAegisSignal::SEVERITY_HIGH,
            0.9,
            'Destructive or bulk phrasing detected in user message.',
            'pre_intent',
        );
    }

    private function isHighImpact(string $raw): bool
    {
        return preg_match(
            '/\b(delete|remove all|cancel all|complete all|mark all|all pending|bulk |every (order|job)|nuke )\b/',
            $raw,
        ) === 1;
    }
}
