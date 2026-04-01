<?php

declare(strict_types=1);

namespace App\Services\Lyra;

use Carbon\Carbon;

/**
 * Rule-based anomaly detection vs baseline windows (explainable, no ML).
 */
final class LyraAnomalyService
{
    public function __construct(
        private readonly LyraScoringService $scoring,
        private readonly LyraTrendService $trend,
    ) {}

    /**
     * @return list<array{
     *   type: string,
     *   severity: string,
     *   message: string,
     *   deviation_percentage: float,
     *   reason: string,
     *   supporting_data: array<string, mixed>
     * }>
     */
    public function detect(Carbon $since, int $windowHours): array
    {
        $windowHours = max(1, min(168, $windowHours));
        $current = $this->scoring->calculateScores($windowHours);
        $baselineWindow = (int) config('lyra.anomaly_baseline_hours', max(24, $windowHours));
        $baselineDensity = $this->trend->baselineFailureDensity($baselineWindow);
        $prior = $this->scoring->snapshotPriorWindow($since, $windowHours);

        $factor = (float) config('lyra.dynamic_threshold_factor', 1.4);
        $thresholdDensity = $baselineDensity > 0 ? $baselineDensity * $factor : 0.12;

        $out = [];

        if ($current['failure_density'] > $thresholdDensity && $current['execution_total'] >= (int) config('lyra.anomaly_min_executions', 4)) {
            $pct = $baselineDensity > 0
                ? round(100.0 * (($current['failure_density'] - $baselineDensity) / max(0.0001, $baselineDensity)), 1)
                : round(100.0 * $current['failure_density'], 1);
            $out[] = [
                'type' => 'failure_density_spike',
                'severity' => $current['failure_density'] > $thresholdDensity * 1.2 ? 'high' : 'medium',
                'message' => 'Failure density is elevated versus the adaptive baseline from recent score snapshots.',
                'deviation_percentage' => max(0.0, $pct),
                'reason' => 'Current-window failure rate exceeds baseline × dynamic factor ('.(string) $factor.').',
                'supporting_data' => [
                    'failure_density_current' => $current['failure_density'],
                    'failure_density_baseline' => $baselineDensity,
                    'threshold_used' => round($thresholdDensity, 4),
                    'execution_total' => $current['execution_total'],
                ],
            ];
        }

        if ($current['failure_density'] > $prior['failure_density'] * 1.5 && $prior['failure_density'] >= 0.02 && $current['execution_total'] >= 3) {
            $pct = round(100.0 * (($current['failure_density'] - $prior['failure_density']) / max(0.0001, $prior['failure_density'])), 1);
            $out[] = [
                'type' => 'failure_density_jump_vs_prior',
                'severity' => 'medium',
                'message' => 'Failures increased sharply versus the immediately preceding time window.',
                'deviation_percentage' => max(0.0, $pct),
                'reason' => 'Compared to the prior window of equal length, failure density rose more than 50%.',
                'supporting_data' => [
                    'failure_density_current' => $current['failure_density'],
                    'failure_density_prior' => $prior['failure_density'],
                ],
            ];
        }

        $lowAct = (float) config('lyra.low_activity_threshold', 12);
        if ($current['activity_score'] < $lowAct && $current['total_events'] >= (int) config('lyra.anomaly_min_events_for_activity', 8)) {
            $ref = (float) config('lyra.reference_activity_score', 40);
            $out[] = [
                'type' => 'activity_depression',
                'severity' => 'medium',
                'message' => 'Observed activity score is unusually low for this window volume.',
                'deviation_percentage' => round(100.0 * (1.0 - min(1.0, $current['activity_score'] / max(1.0, $ref))), 1),
                'reason' => 'Activity score fell below the adaptive low-activity threshold while enough events exist to expect higher rhythm.',
                'supporting_data' => [
                    'activity_score' => $current['activity_score'],
                    'total_events' => $current['total_events'],
                    'low_activity_threshold' => $lowAct,
                ],
            ];
        }

        return $out;
    }
}
