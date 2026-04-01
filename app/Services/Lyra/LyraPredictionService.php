<?php

declare(strict_types=1);

namespace App\Services\Lyra;

use App\Models\LyraEvent;
use Carbon\Carbon;

final class LyraPredictionService
{
    public function __construct(
        private readonly LyraTimeService $time,
        private readonly LyraScoringService $scoring,
        private readonly LyraTrendService $trend,
        private readonly LyraAdaptiveService $adaptive,
    ) {}

    /**
     * @return array{
     *   messages: list<string>,
     *   detail: list<array{message: string, reason: string, supporting_data: array<string, mixed>}>
     * }
     */
    public function generate(Carbon $since, int $windowHours): array
    {
        if (! (bool) config('lyra.prediction_enabled', true)) {
            return ['messages' => [], 'detail' => []];
        }

        $windowHours = max(1, min(168, $windowHours));
        $detail = [];

        $current = $this->scoring->calculateScores($windowHours);
        $prior = $this->scoring->snapshotPriorWindow($since, $windowHours);
        $baselineDensity = $this->trend->baselineFailureDensity((int) config('lyra.prediction_baseline_hours', 24));
        $dynFactor = (float) config('lyra.dynamic_threshold_factor', 1.4);

        if ($current['failure_density'] > max($prior['failure_density'] * 1.35, $baselineDensity * $dynFactor)
            && $current['execution_total'] >= (int) config('lyra.prediction_min_exec', 4)) {
            $detail[] = [
                'message' => 'Failure spike likely: current density exceeds both the prior window and adaptive baseline.',
                'reason' => 'Rule: failure_density_current > max(prior×1.35, baseline×dynamic_factor) with enough executions.',
                'supporting_data' => [
                    'failure_density_current' => $current['failure_density'],
                    'failure_density_prior' => $prior['failure_density'],
                    'baseline_failure_density' => $baselineDensity,
                    'dynamic_factor' => $dynFactor,
                ],
            ];
        }

        $idleNow = $current['idle_events'];
        if ($idleNow > $prior['idle_events'] * 1.5 && $idleNow >= 3) {
            $detail[] = [
                'message' => 'Inactivity risk rising — idle detections are climbing vs the previous window.',
                'reason' => 'Rule: idle count increased 50%+ over the prior period with at least three events.',
                'supporting_data' => [
                    'idle_current' => $idleNow,
                    'idle_prior' => $prior['idle_events'],
                ],
            ];
        }

        $trend = $this->trend->compareTrend($windowHours);
        if ($trend['state'] === 'degrading') {
            $detail[] = [
                'message' => 'Workflow delays may worsen — stored score snapshots show degrading reliability.',
                'reason' => 'Trend service compared first vs second half of recent snapshots and found degradation.',
                'supporting_data' => $trend['supporting_data'],
            ];
        }

        $topSignal = $this->adaptive->topSignals(1)[0] ?? null;
        if ($topSignal !== null && $topSignal['weight'] >= (float) config('lyra.prediction_signal_weight_floor', 25)
            && str_contains($topSignal['signal_key'], 'failure')) {
            $detail[] = [
                'message' => 'Elevated weighted failure signal suggests another failure wave if uncorrected.',
                'reason' => 'Top weighted adaptive signal is failure-oriented above the prediction floor.',
                'supporting_data' => $topSignal,
            ];
        }

        $durations = $this->time->jobDurationsInWindow($since);
        if ($durations !== []) {
            $avg = array_sum($durations) / count($durations);
            foreach ($durations as $jobId => $sec) {
                if ($avg > 0 && $sec > $avg * 1.5) {
                    $detail[] = [
                        'message' => 'Job '.$jobId.' likely to run late — status cadence exceeds cohort average.',
                        'reason' => 'Rule-based comparison of inter-status duration vs mean for jobs in this window.',
                        'supporting_data' => ['job_id' => $jobId, 'seconds' => $sec, 'cohort_avg_seconds' => $avg],
                    ];
                }
            }
        }

        $blockCount = LyraEvent::query()
            ->where('created_at', '>=', $since)
            ->where('event_type', LyraEventType::EXECUTION_EVENT)
            ->where('execution_status', 'blocked')
            ->count();
        $blockThreshold = max(3, (int) ceil($current['execution_total'] * 0.15));
        if ($blockCount >= $blockThreshold && $current['execution_total'] >= 6) {
            $detail[] = [
                'message' => 'Friction may continue — blocked executions are a large share of volume.',
                'reason' => 'Blocked count exceeds adaptive share threshold relative to executions.',
                'supporting_data' => ['blocked' => $blockCount, 'executions' => $current['execution_total'], 'threshold' => $blockThreshold],
            ];
        }

        $customerBlocks = LyraEvent::query()
            ->where('created_at', '>=', $since)
            ->where('event_type', LyraEventType::EXECUTION_EVENT)
            ->where('execution_status', 'blocked')
            ->where(function ($q): void {
                $q->where('intent', 'like', '%customer%')
                    ->orWhere('intent', 'like', '%payment%')
                    ->orWhere('intent', 'like', '%invoice%');
            })
            ->count();
        if ($customerBlocks > 3) {
            $detail[] = [
                'message' => 'Payment/customer workflows may stall — multiple money-path blocks observed.',
                'reason' => 'Blocked executions on customer/payment/invoice heuristics exceeded three in window.',
                'supporting_data' => ['customer_blocks' => $customerBlocks],
            ];
        }

        $idleByEmployee = LyraEvent::query()
            ->where('created_at', '>=', $since)
            ->where('event_type', LyraEventType::IDLE_DETECTED)
            ->whereNotNull('entity_id')
            ->selectRaw('entity_id, count(*) as c')
            ->groupBy('entity_id')
            ->get();
        foreach ($idleByEmployee as $row) {
            if ((int) $row->c >= 2) {
                $detail[] = [
                    'message' => 'Employee '.$row->entity_id.' faces inactivity risk — repeated idle signals.',
                    'reason' => 'Rule: two or more idle_detected rows within window for the same employee.',
                    'supporting_data' => ['employee_id' => $row->entity_id, 'idle_events' => (int) $row->c],
                ];
            }
        }

        $detailOut = [];
        $seenMsg = [];
        foreach ($detail as $d) {
            $m = (string) $d['message'];
            if ($m === '' || isset($seenMsg[$m])) {
                continue;
            }
            $seenMsg[$m] = true;
            $detailOut[] = $d;
        }

        return [
            'messages' => array_keys($seenMsg),
            'detail' => $detailOut,
        ];
    }
}
