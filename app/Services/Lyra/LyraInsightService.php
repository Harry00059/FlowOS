<?php

declare(strict_types=1);

namespace App\Services\Lyra;

use App\Models\LyraEvent;
use Carbon\Carbon;

final class LyraInsightService
{
    public function __construct(
        private readonly LyraScoringService $scoring,
        private readonly LyraAdaptiveService $adaptive,
        private readonly LyraEventStore $store,
        private readonly LyraFingerprintService $fingerprint,
        private readonly LyraAnomalyService $anomaly,
        private readonly LyraTrendService $trend,
    ) {}

    /**
     * @return array{
     *   messages: list<string>,
     *   detail: list<array{
     *     message: string,
     *     reason: string,
     *     supporting_data: array<string, mixed>,
     *     insight_fingerprint: string,
     *     category: string
     *   }>,
     *   fingerprints: list<string>,
     *   anomalies: list<array<string, mixed>>
     * }
     */
    public function generate(Carbon $since, int $windowHours): array
    {
        $windowHours = max(1, min(168, $windowHours));
        $scores = $this->scoring->calculateScores($windowHours);
        $baselineDensity = $this->trend->baselineFailureDensity((int) config('lyra.insight_baseline_hours', 24));
        $dynFactor = (float) config('lyra.dynamic_threshold_factor', 1.4);
        $dynThreshold = max(0.03, $baselineDensity * $dynFactor);

        $anomalies = $this->anomaly->detect($since, $windowHours);

        $detail = [];

        if ($scores['failure_density'] >= $dynThreshold && $scores['execution_total'] >= (int) config('lyra.insight_min_executions', 3)) {
            $detail[] = $this->item(
                category: 'failure_rate',
                message: 'High failure rate versus adaptive baseline: '.round(100 * $scores['failure_density'], 1)
                    .'% of executions failed (baseline density '.round(100 * $baselineDensity, 1).'% × factor '.(string) $dynFactor.').',
                reason: 'Failure density in the window exceeds the rolling snapshot baseline scaled by a self-adjusting factor.',
                supporting: [
                    'failure_density' => $scores['failure_density'],
                    'baseline_failure_density' => $baselineDensity,
                    'threshold' => $dynThreshold,
                    'executions' => $scores['execution_total'],
                ],
            );
        }

        if ($scores['workflow_stability'] < 70 && $scores['execution_total'] >= 5) {
            $detail[] = $this->item(
                category: 'workflow_stability',
                message: 'Workflow stability score is depressed by combined failure and block pressure.',
                reason: 'Composite stability derived from failure and block densities dropped below 70 with enough executions to trust the signal.',
                supporting: [
                    'workflow_stability' => $scores['workflow_stability'],
                    'failure_density' => $scores['failure_density'],
                    'blocked_executions' => $scores['execution_blocked'],
                ],
            );
        }

        if ($scores['idle_events'] >= (int) config('lyra.insight_idle_threshold', 5)) {
            $detail[] = $this->item(
                category: 'inactivity',
                message: 'Elevated idle-detection events suggest uneven workforce cadence.',
                reason: 'Idle-detect events crossed the configured insight threshold for this window.',
                supporting: ['idle_events' => $scores['idle_events']],
            );
        }

        foreach ($anomalies as $a) {
            $detail[] = $this->item(
                category: 'anomaly:'.$a['type'],
                message: (string) $a['message'],
                reason: (string) $a['reason'],
                supporting: array_merge($a['supporting_data'], [
                    'anomaly_type' => $a['type'],
                    'severity' => $a['severity'],
                    'deviation_percentage' => $a['deviation_percentage'],
                ]),
            );
        }

        $trend = $this->trend->compareTrend($windowHours);
        if (in_array($trend['state'], ['degrading', 'instability'], true)) {
            $detail[] = $this->item(
                category: 'trend:'.$trend['state'],
                message: (string) $trend['summary'],
                reason: (string) $trend['reason'],
                supporting: $trend['supporting_data'],
            );
        }

        foreach ($this->adaptive->topSignals(6) as $sig) {
            if (! str_starts_with((string) $sig['signal_key'], 'pattern.')) {
                continue;
            }
            $detail[] = $this->item(
                category: 'signal',
                message: 'Weighted signal '.$sig['signal_key'].' (weight '.$sig['weight'].', confidence '.$sig['signal_confidence'].').',
                reason: 'Adaptive layer accumulated evidence for this pattern with decay-aware weighting.',
                supporting: $sig,
            );
        }

        $fpUser = $this->fingerprint->failuresByUser($since);
        if ($fpUser['total'] > 0 && isset($fpUser['top'][0]) && $fpUser['top'][0]['share'] >= 0.25) {
            $top = $fpUser['top'][0];
            $detail[] = $this->item(
                category: 'fingerprint:user',
                message: 'Primary failure contributor by employee bucket: '.$top['key'].' ('.round(100 * $top['share'], 1).'% of failures).',
                reason: $fpUser['reason'],
                supporting: ['top' => $fpUser['top'], 'total_failures' => $fpUser['total']],
            );
        }

        $fpIntent = $this->fingerprint->failuresByIntent($since);
        if ($fpIntent['total'] > 0 && isset($fpIntent['top'][0]) && $fpIntent['top'][0]['share'] >= 0.2) {
            $top = $fpIntent['top'][0];
            $detail[] = $this->item(
                category: 'fingerprint:intent',
                message: 'Dominant failing intent: '.$top['key'].' ('.round(100 * $top['share'], 1).'% share).',
                reason: $fpIntent['reason'],
                supporting: ['top' => $fpIntent['top'], 'total_failures' => $fpIntent['total']],
            );
        }

        $blocked = LyraEvent::query()
            ->where('created_at', '>=', $since)
            ->where('event_type', LyraEventType::EXECUTION_EVENT)
            ->where('execution_status', 'blocked')
            ->count();
        if ($blocked > 0) {
            $detail[] = $this->item(
                category: 'blocked_flows',
                message: (string) $blocked.' flow execution(s) blocked or awaiting confirmation in this window.',
                reason: 'Counted execution events with blocked/finalizer state in lyra_events.',
                supporting: ['blocked_count' => $blocked],
            );
        }

        $invoiceBlocked = LyraEvent::query()
            ->where('created_at', '>=', $since)
            ->where('event_type', LyraEventType::EXECUTION_EVENT)
            ->where('execution_status', 'blocked')
            ->where(function ($q): void {
                $q->where('intent', 'like', '%invoice%')
                    ->orWhere('intent', 'like', '%INVOICE%');
            })
            ->count();
        if ($invoiceBlocked > 0) {
            $detail[] = $this->item(
                category: 'invoice_block',
                message: (string) $invoiceBlocked.' invoice-related flow(s) blocked in this window.',
                reason: 'Blocked executions whose intent matches invoice heuristics.',
                supporting: ['invoice_blocked' => $invoiceBlocked],
            );
        }

        $detail = $this->uniqueByFingerprint($detail);

        $prints = [];
        foreach ($detail as $row) {
            $this->persistInsightEvent($row, $since);
            $prints[] = $row['insight_fingerprint'];
        }

        $messages = array_values(array_map(static fn (array $r): string => $r['message'], $detail));

        return [
            'messages' => $messages,
            'detail' => $detail,
            'fingerprints' => array_values(array_unique($prints)),
            'anomalies' => $anomalies,
        ];
    }

    /**
     * @param  array<string, mixed>  $supporting
     * @return array{message: string, reason: string, supporting_data: array<string, mixed>, insight_fingerprint: string, category: string}
     */
    private function item(string $category, string $message, string $reason, array $supporting): array
    {
        return [
            'message' => $message,
            'reason' => $reason,
            'supporting_data' => $supporting,
            'insight_fingerprint' => $this->normalizeFingerprint($category, $message),
            'category' => $category,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function uniqueByFingerprint(array $rows): array
    {
        $out = [];
        $seen = [];
        foreach ($rows as $r) {
            $fp = (string) ($r['insight_fingerprint'] ?? '');
            if ($fp === '' || isset($seen[$fp])) {
                continue;
            }
            $seen[$fp] = true;
            $out[] = $r;
        }

        return $out;
    }

    private function normalizeFingerprint(string $category, string $message): string
    {
        return hash('sha256', strtolower(trim($category)).'|'.strtolower(trim($message)));
    }

    /**
     * @param  array{message: string, reason: string, supporting_data: array<string, mixed>, insight_fingerprint: string, category: string}  $row
     */
    private function persistInsightEvent(array $row, Carbon $since): void
    {
        $fp = $row['insight_fingerprint'];
        $cutoffHours = (int) config('lyra.insight_dedupe_hours', 24);
        $recent = LyraEvent::query()
            ->where('event_type', LyraEventType::INSIGHT_GENERATED)
            ->where('created_at', '>=', Carbon::now()->subHours(max(1, $cutoffHours)))
            ->where('source', 'lyra')
            ->select(['metadata', 'outputs_small'])
            ->limit(400)
            ->get();

        foreach ($recent as $e) {
            $os = is_array($e->outputs_small) ? $e->outputs_small : [];
            if (($os['insight_fingerprint'] ?? '') === $fp) {
                return;
            }
            $m = is_array($e->metadata) ? $e->metadata : [];
            if (($m['insight_fingerprint'] ?? '') === $fp) {
                return;
            }
        }

        $conf = $this->calibrateConfidence($row);

        $this->store->insert(
            eventType: LyraEventType::INSIGHT_GENERATED,
            flowTraceId: null,
            intent: '',
            entity: null,
            entityId: null,
            actorType: 'system',
            actorId: null,
            inputs: ['window_since' => $since->toIso8601String()],
            outputsFull: [
                'text' => $row['message'],
                'reason' => $row['reason'],
                'supporting_data' => $row['supporting_data'],
                'insight_fingerprint' => $fp,
            ],
            executionStatus: 'success',
            metadata: [
                'insight_fingerprint' => $fp,
                'insight_category' => $row['category'],
            ],
            outputsSmall: [
                'text' => $row['message'],
                'reason' => $row['reason'],
                'supporting_data' => $row['supporting_data'],
                'insight_fingerprint' => $fp,
                'category' => $row['category'],
            ],
            sequenceNo: null,
            parentEventId: null,
            source: 'lyra',
            confidence: $conf,
        );
    }

    /**
     * @param  array{message: string, reason: string, supporting_data: array<string, mixed>, insight_fingerprint: string, category: string}  $row
     */
    private function calibrateConfidence(array $row): string
    {
        if (str_starts_with($row['category'], 'anomaly:') && (($row['supporting_data']['severity'] ?? '') === 'high')) {
            return 'high';
        }
        if ($row['category'] === 'failure_rate' || $row['category'] === 'fingerprint:user') {
            return 'high';
        }
        if ($row['category'] === 'signal') {
            return 'medium';
        }

        return 'medium';
    }
}
