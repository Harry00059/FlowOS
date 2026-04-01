<?php

declare(strict_types=1);

namespace App\Services\FlowCrew\FlowAegis\Detectors;

use App\Services\FlowCrew\FlowAegis\FlowAegisSignal;
use App\Services\FlowCrew\FlowCrewContext;
use App\Services\FlowCrew\FlowCrewTrace;

final class DriftFlowAegisDetector implements FlowAegisDetectorInterface
{
    private const RATIO_HIGH = 0.35;

    public function analyze(FlowCrewContext $context, FlowCrewTrace $trace): ?FlowAegisSignal
    {
        $pre = $this->extractPreIonaNormalized($trace);
        $post = $trace->normalizedPostIona;

        if ($pre === null || $post === null || $pre === [] || $post === []) {
            return null;
        }

        $ratio = DriftMetrics::computeDriftRatio($pre, $post);
        if ($ratio < 0.12) {
            return null;
        }

        $severity = $ratio >= self::RATIO_HIGH
            ? FlowAegisSignal::SEVERITY_HIGH
            : FlowAegisSignal::SEVERITY_MEDIUM;

        $confidence = min(1.0, $ratio + 0.15);

        return new FlowAegisSignal(
            'drift_intent',
            $severity,
            $confidence,
            sprintf('Pre- vs post-IONA normalization drift ratio %.2f.', $ratio),
            'post_iona',
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    private function extractPreIonaNormalized(FlowCrewTrace $trace): ?array
    {
        $snap = $trace->input['pack_snapshot'] ?? null;
        if (! is_array($snap)) {
            return null;
        }
        $n = $snap['normalized_pre_iona'] ?? null;

        return is_array($n) ? $n : null;
    }
}
