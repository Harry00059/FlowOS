<?php

declare(strict_types=1);

namespace App\Support\Smoke;

use App\Models\LyraEvent;
use App\Models\LyraScoreSnapshot;
use App\Services\Lyra\LyraAdaptiveService;
use App\Services\Lyra\LyraAnomalyService;
use App\Services\Lyra\LyraEventStore;
use App\Services\Lyra\LyraEventType;
use App\Services\Lyra\LyraFingerprintService;
use App\Services\Lyra\LyraInsightService;
use App\Services\Lyra\LyraPredictionService;
use App\Services\Lyra\LyraScoringService;
use App\Services\Lyra\LyraTrendService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Observes Lyra v4/v5 behavior using controlled inserts + read-only service calls.
 * Does not modify FlowCrew or core execution logic.
 */
final class LyraSmokeTestRunner
{
    private const WINDOW_HOURS = 2;

    private const USER_ID = 999_901;

    private const JOB_ID = 999_902;

    private const INTENT = 'SMOKE_TEST_FAILURE_INTENT';

    /**
     * @return array{
     *   results: array<string, bool>,
     *   overall_pass: bool,
     *   scores: array<string, mixed>|null,
     *   signals: list<array<string, mixed>>,
     *   anomalies: list<array<string, mixed>>,
     *   insights_detail: list<array<string, mixed>>,
     *   predictions_detail: list<array<string, mixed>>,
     *   trend_summary: array<string, mixed>|null,
     *   failures_by_user: array<string, mixed>|null,
     *   errors: list<string>,
     *   dedupe_second_insight_rows_delta: int|null
     * }
     */
    public function run(): array
    {
        $errors = [];
        $windowHours = self::WINDOW_HOURS;
        $startTime = Carbon::now()->subHours($windowHours);

        $scores = null;
        $signals = [];
        $anomalies = [];
        $insightsDetail = [];
        $predictionsDetail = [];
        $trendSummary = null;
        $failuresByUser = null;
        $dedupeDelta = null;

        try {
            $store = app(LyraEventStore::class);
            $this->seedScenario($store, $startTime, $errors);
        } catch (Throwable $e) {
            $errors[] = 'seed: '.$e->getMessage();
        }

        try {
            app(LyraAdaptiveService::class)->digest($startTime);
        } catch (Throwable $e) {
            $errors[] = 'adaptive.digest: '.$e->getMessage();
        }

        try {
            $scores = app(LyraScoringService::class)->calculateScores($windowHours);
        } catch (Throwable $e) {
            $errors[] = 'scoring: '.$e->getMessage();
        }

        try {
            if (is_array($scores)) {
                app(LyraTrendService::class)->recordSnapshot($scores);
                app(LyraTrendService::class)->recordSnapshot($scores);
            }
        } catch (Throwable $e) {
            $errors[] = 'trend.recordSnapshot: '.$e->getMessage();
        }

        try {
            $failuresByUser = app(LyraFingerprintService::class)->failuresByUser($startTime);
        } catch (Throwable $e) {
            $errors[] = 'fingerprint: '.$e->getMessage();
        }

        try {
            $anomalies = app(LyraAnomalyService::class)->detect($startTime, $windowHours);
        } catch (Throwable $e) {
            $errors[] = 'anomaly: '.$e->getMessage();
        }

        try {
            $trendSummary = app(LyraTrendService::class)->compareTrend($windowHours);
        } catch (Throwable $e) {
            $errors[] = 'trend.compare: '.$e->getMessage();
        }

        try {
            $pack1 = app(LyraInsightService::class)->generate($startTime, $windowHours);
            $insightsDetail = $pack1['detail'];
            $insightRowsMid = LyraEvent::query()
                ->where('event_type', LyraEventType::INSIGHT_GENERATED)
                ->where('source', 'lyra')
                ->count();
            $pack2 = app(LyraInsightService::class)->generate($startTime, $windowHours);
            $insightRowsEnd = LyraEvent::query()
                ->where('event_type', LyraEventType::INSIGHT_GENERATED)
                ->where('source', 'lyra')
                ->count();
            $dedupeDelta = $insightRowsEnd - $insightRowsMid;
            if (count($pack2['detail']) !== count($pack1['detail'])) {
                $errors[] = 'insight_generate: detail count changed between runs';
            }
        } catch (Throwable $e) {
            $errors[] = 'insight: '.$e->getMessage();
        }

        try {
            $pred = app(LyraPredictionService::class)->generate($startTime, $windowHours);
            $predictionsDetail = $pred['detail'];
        } catch (Throwable $e) {
            $errors[] = 'prediction: '.$e->getMessage();
        }

        try {
            $signals = app(LyraAdaptiveService::class)->topSignals(30);
        } catch (Throwable $e) {
            $errors[] = 'adaptive.topSignals: '.$e->getMessage();
        }

        $explainOk = $this->validateExplainability($insightsDetail, $predictionsDetail);

        $results = [
            'signals_detected' => $signals !== [] && count($signals) > 0,
            'high_weight_signal' => $this->anySignalWeightAbove($signals, 2.0),
            'fingerprint_detected' => is_array($failuresByUser)
                && (($failuresByUser['total'] ?? 0) > 0 || ($failuresByUser['top'] ?? []) !== []),
            'anomaly_detected' => $anomalies !== [],
            'trend_generated' => is_array($trendSummary) && (($trendSummary['summary'] ?? '') !== ''
                || ($trendSummary['state'] ?? '') !== ''),
            'insights_generated' => $insightsDetail !== [],
            'predictions_generated' => $predictionsDetail !== [],
            'explainability' => $explainOk,
            'deduplication' => $dedupeDelta === 0 && $insightsDetail !== [],
        ];

        $overall = ! in_array(false, $results, true) && $errors === [];

        Log::info('lyra.smoke_test', [
            'scores' => $scores,
            'signals' => $signals,
            'anomalies' => $anomalies,
            'insights' => $insightsDetail,
            'predictions' => $predictionsDetail,
            'trends' => $trendSummary,
            'results' => $results,
            'overall' => $overall,
            'failures_by_user' => $failuresByUser,
            'errors' => $errors,
            'dedupe_new_rows_after_second_insight_run' => $dedupeDelta,
        ]);

        return [
            'results' => $results,
            'overall_pass' => $overall,
            'scores' => $scores,
            'signals' => $signals,
            'anomalies' => $anomalies,
            'insights_detail' => $insightsDetail,
            'predictions_detail' => $predictionsDetail,
            'trend_summary' => $trendSummary,
            'failures_by_user' => $failuresByUser,
            'errors' => $errors,
            'dedupe_second_insight_rows_delta' => $dedupeDelta,
        ];
    }

    /**
     * @param  list<string>  $errors
     */
    private function seedScenario(LyraEventStore $store, Carbon $startTime, array &$errors): void
    {
        $jobId = self::JOB_ID;
        $userId = self::USER_ID;
        $intent = self::INTENT;

        $this->seedLowBaselineSnapshots($errors);

        $priorAnchor = $startTime->copy()->subHour();
        for ($i = 0; $i < 10; $i++) {
            try {
                $intentOk = 'SMOKE_PRIOR_OK_'.$i;
                $this->insertAt(
                    $priorAnchor->copy()->addMinutes($i * 4),
                    LyraEventType::EXECUTION_EVENT,
                    $intentOk,
                    'job',
                    $jobId,
                    'employee',
                    $userId,
                    ['smoke_prior' => true],
                    ['ok' => true],
                    'success',
                    ['smoke_test' => true],
                    $this->outputsSmall($userId, $jobId, $intentOk, 'success'),
                );
            } catch (Throwable $e) {
                $errors[] = 'seed_prior_ok_'.$i.': '.$e->getMessage();
            }
        }

        for ($i = 0; $i < 5; $i++) {
            try {
                $small = $this->outputsSmall($userId, $jobId, $intent, 'success');
                $store->insert(
                    eventType: LyraEventType::EXECUTION_EVENT,
                    flowTraceId: 'smoke_trace_ok_'.$i,
                    intent: $intent,
                    entity: 'job',
                    entityId: $jobId,
                    actorType: 'employee',
                    actorId: $userId,
                    inputs: ['smoke_test' => true],
                    outputsFull: ['smoke' => true, 'i' => $i],
                    executionStatus: 'success',
                    metadata: ['smoke_test' => true],
                    outputsSmall: $small,
                    sequenceNo: null,
                    parentEventId: null,
                    source: 'user',
                    confidence: 'high',
                );
            } catch (Throwable $e) {
                $errors[] = 'seed_success_'.$i.': '.$e->getMessage();
            }
        }

        for ($i = 0; $i < 8; $i++) {
            try {
                $small = $this->outputsSmall($userId, $jobId, $intent, 'failed');
                $store->insert(
                    eventType: LyraEventType::EXECUTION_EVENT,
                    flowTraceId: 'smoke_trace_fail_'.$i,
                    intent: $intent,
                    entity: 'job',
                    entityId: $jobId,
                    actorType: 'employee',
                    actorId: $userId,
                    inputs: ['smoke_test' => true],
                    outputsFull: ['smoke' => true, 'fail_i' => $i],
                    executionStatus: 'failed',
                    metadata: ['smoke_test' => true],
                    outputsSmall: $small,
                    sequenceNo: null,
                    parentEventId: null,
                    source: 'user',
                    confidence: 'medium',
                );
            } catch (Throwable $e) {
                $errors[] = 'seed_fail_'.$i.': '.$e->getMessage();
            }
        }

        $idleOffsets = [0, 30, 60, 90];
        foreach ($idleOffsets as $m) {
            try {
                $this->insertAt(
                    $startTime->copy()->addMinutes($m),
                    LyraEventType::IDLE_DETECTED,
                    '',
                    'employee',
                    $userId,
                    'system',
                    null,
                    [],
                    [],
                    'success',
                    ['smoke_test' => true, 'employee_id' => $userId],
                    [
                        'user_id' => $userId,
                        'job_id' => null,
                        'intent' => '',
                        'execution_status' => 'success',
                        'reason' => 'smoke_idle',
                    ],
                );
            } catch (Throwable $e) {
                $errors[] = 'seed_idle_'.$m.': '.$e->getMessage();
            }
        }

        $revolutions = [
            ['Pending', 'Printing'],
            ['Printing', 'Pending'],
            ['Pending', 'Printing'],
            ['Printing', 'Design'],
        ];
        $t = $startTime->copy()->addMinutes(15);
        foreach ($revolutions as $pair) {
            try {
                $this->insertAt(
                    $t->copy(),
                    LyraEventType::JOB_STATUS_UPDATED,
                    'UPDATE_STATUS',
                    'job',
                    $jobId,
                    'employee',
                    $userId,
                    [
                        'old_status' => $pair[0],
                        'new_status' => $pair[1],
                        'smoke_test' => true,
                    ],
                    ['job_id' => $jobId, 'status' => $pair[1]],
                    'success',
                    ['smoke_test' => true],
                    [
                        'user_id' => $userId,
                        'job_id' => $jobId,
                        'intent' => 'UPDATE_STATUS',
                        'execution_status' => 'success',
                        'old_status' => $pair[0],
                        'new_status' => $pair[1],
                    ],
                );
                $t->addMinutes(5);
            } catch (Throwable $e) {
                $errors[] = 'seed_job_status: '.$e->getMessage();
            }
        }
    }

    /**
     * @param  array<string, mixed>  $inputs
     * @param  array<string, mixed>  $outputsFull
     * @param  array<string, mixed>|null  $metadata
     * @param  array<string, mixed>|null  $outputsSmall
     */
    /**
     * @param  list<string>  $errors
     */
    private function seedLowBaselineSnapshots(array &$errors): void
    {
        if (! (bool) config('lyra.enabled', true)) {
            return;
        }

        try {
            for ($i = 0; $i < 6; $i++) {
                LyraScoreSnapshot::query()->create([
                    'reliability_score' => 97.0,
                    'failure_density' => 0.02,
                    'workflow_stability' => 96.0,
                    'activity_score' => 55.0,
                    'recorded_at' => Carbon::now()->subHours(22 - $i),
                ]);
            }
        } catch (Throwable $e) {
            $errors[] = 'seed_baseline_snapshots: '.$e->getMessage();
        }
    }

    private function insertAt(
        Carbon $at,
        string $eventType,
        string $intent,
        ?string $entity,
        ?int $entityId,
        string $actorType,
        ?int $actorId,
        array $inputs,
        array $outputsFull,
        string $executionStatus,
        ?array $metadata,
        ?array $outputsSmall,
    ): void {
        if (! (bool) config('lyra.enabled', true)) {
            return;
        }

        LyraEvent::query()->create([
            'id' => (string) Str::uuid(),
            'flow_trace_id' => null,
            'event_type' => $eventType,
            'sequence_no' => null,
            'parent_event_id' => null,
            'source' => 'lyra',
            'confidence' => 'medium',
            'outputs_small' => $outputsSmall,
            'outputs_full' => $outputsFull,
            'intent' => $intent,
            'entity' => $entity,
            'entity_id' => $entityId,
            'actor_type' => $actorType,
            'actor_id' => $actorId,
            'inputs' => $inputs,
            'outputs' => $outputsFull,
            'execution_status' => $executionStatus,
            'metadata' => $metadata,
            'created_at' => $at,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function outputsSmall(int $userId, int $jobId, string $intent, string $executionStatus): array
    {
        return [
            'user_id' => $userId,
            'job_id' => $jobId,
            'intent' => $intent,
            'execution_status' => $executionStatus,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $signals
     */
    private function anySignalWeightAbove(array $signals, float $min): bool
    {
        foreach ($signals as $s) {
            if (((float) ($s['weight'] ?? 0)) > $min) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<array<string, mixed>>  $insights
     * @param  list<array<string, mixed>>  $predictions
     */
    private function validateExplainability(array $insights, array $predictions): bool
    {
        if ($insights === [] && $predictions === []) {
            return false;
        }

        foreach ($insights as $row) {
            if (! isset($row['reason']) || ! is_string($row['reason']) || trim($row['reason']) === '') {
                return false;
            }
            if (! isset($row['supporting_data']) || ! is_array($row['supporting_data'])) {
                return false;
            }
        }
        foreach ($predictions as $row) {
            if (! isset($row['reason']) || ! is_string($row['reason']) || trim($row['reason']) === '') {
                return false;
            }
            if (! isset($row['supporting_data']) || ! is_array($row['supporting_data'])) {
                return false;
            }
        }

        return true;
    }
}
