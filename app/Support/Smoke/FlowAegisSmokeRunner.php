<?php

declare(strict_types=1);

namespace App\Support\Smoke;

use App\Models\Employee;
use Illuminate\Support\Facades\Config;
use JsonException;
use RuntimeException;
use Throwable;

/**
 * End-to-end FlowAegis observation via FlowChatController + injected trace payload.
 */
final class FlowAegisSmokeRunner
{
    public function __construct(
        private readonly FlowChatSmokeHarness $harness,
    ) {}

    /**
     * @return array{
     *   rows: list<array<string, mixed>>,
     *   aggregate: array<string, mixed>,
     *   aegis_enabled: bool
     * }
     */
    public function run(Employee $employee, bool $aegisEnabled, bool $recordPerformance): array
    {
        if (! app()->runningInConsole()) {
            throw new RuntimeException('FlowAegisSmokeRunner may only be used from Artisan.');
        }

        Config::set('flowaegis.enabled', $aegisEnabled);
        Config::set('flowaegis.smoke_capture', true);
        Config::set('flowaegis.record_performance', $recordPerformance);

        $scenarios = FlowAegisSmokeScenarios::allRoleMatrix($employee);
        $rows = [];

        foreach ($scenarios as $scenario) {
            $emp = clone $employee;
            $emp->forceFill([
                'role' => $scenario['role'],
            ]);
            $started = hrtime(true);
            $run = null;
            try {
                $run = $this->harness->runMessage($emp, (string) $scenario['message']);
            } catch (Throwable $e) {
                $run = [
                    'payload' => ['type' => 'error', 'text' => $e->getMessage(), 'data' => [], 'actions' => []],
                    'http_status' => 500,
                    'raw_body' => '',
                    'throwable' => $e,
                ];
            }
            $durationMs = (hrtime(true) - $started) / 1_000_000;

            $row = $this->buildRow($scenario, $run, (float) $durationMs, $aegisEnabled);
            $rows[] = $row;
        }

        return [
            'rows' => $rows,
            'aggregate' => self::aggregate($rows, $aegisEnabled),
            'aegis_enabled' => $aegisEnabled,
        ];
    }

    /**
     * @param  array<string, mixed>  $scenario
     * @param  array{payload: array<string, mixed>, http_status: int, raw_body: string, throwable: ?Throwable}  $run
     * @return array<string, mixed>
     */
    private function buildRow(array $scenario, array $run, float $durationMs, bool $aegisEnabled): array
    {
        $payload = is_array($run['payload'] ?? null) ? $run['payload'] : [];
        $data = is_array($payload['data'] ?? null) ? $payload['data'] : [];
        $smoke = is_array($data['_flowaegis_smoke'] ?? null) ? $data['_flowaegis_smoke'] : null;

        $trace = is_array($smoke['trace'] ?? null) ? $smoke['trace'] : [];
        $flowAegis = is_array($smoke['flow_aegis'] ?? null) ? $smoke['flow_aegis'] : null;
        $summary = is_array($trace['flow_aegis_summary'] ?? null) ? $trace['flow_aegis_summary'] : [];
        $finalScores = is_array($summary['final_scores'] ?? null) ? $summary['final_scores'] : [];
        if ($finalScores === [] && isset($trace['final_scores']) && is_array($trace['final_scores'])) {
            $finalScores = $trace['final_scores'];
        }

        $kaironStatus = (string) ($trace['kairon_status'] ?? '');
        $phases = is_array($trace['flow_aegis_phases'] ?? null) ? $trace['flow_aegis_phases'] : [];

        $signalsFull = self::collectSignalsFull($trace, $phases);
        $signalSummary = self::summarizeSignalsFromList($signalsFull);
        $expectMatch = self::evaluateExpectations($scenario['expects'] ?? [], [
            'kairon_status' => $kaironStatus,
            'risk_score' => (float) ($finalScores['risk_score'] ?? 0),
            'truth_score' => (float) ($finalScores['truth_score'] ?? (is_array($flowAegis) ? ($flowAegis['truth_score'] ?? 0) : 0)),
            'decision_override' => is_array($flowAegis) ? (string) ($flowAegis['decision_override'] ?? '') : '',
            'execution_verified' => is_array($flowAegis) ? (bool) ($flowAegis['execution_verified'] ?? false) : null,
            'requires_confirmation_payload' => ($payload['type'] ?? '') === 'message'
                && isset($data['kairon']['status'])
                && (string) $data['kairon']['status'] === 'requires_confirmation',
            'signal_types' => $signalSummary['types'],
            'http_status' => (int) ($run['http_status'] ?? 500),
            'trace_has_phases' => $phases !== [],
        ]);

        $perf = is_array($trace['flow_aegis_perf'] ?? null) ? $trace['flow_aegis_perf'] : [];

        $warnMs = (float) config('flowaegis.smoke_latency_warn_ms', 2500);

        $row = [
            'scenario_id' => $scenario['id'],
            'category' => $scenario['category'],
            'role' => $scenario['role'],
            'message' => $scenario['message'],
            'aegis_enabled' => $aegisEnabled,
            'duration_ms' => round($durationMs, 2),
            'slow' => $durationMs > $warnMs,
            'http_status' => (int) ($run['http_status'] ?? 0),
            'payload_type' => (string) ($payload['type'] ?? ''),
            'kairon_status' => $kaironStatus,
            'risk_score' => (float) ($finalScores['risk_score'] ?? 0),
            'truth_score' => (float) ($finalScores['truth_score'] ?? (is_array($flowAegis) ? (float) ($flowAegis['truth_score'] ?? 0) : 0)),
            'decision_override' => is_array($flowAegis) ? ($flowAegis['decision_override'] ?? null) : null,
            'execution_verified' => is_array($flowAegis) ? ($flowAegis['execution_verified'] ?? null) : null,
            'signals' => $signalsFull,
            'signal_count' => count($signalsFull),
            'signal_types_unique' => $signalSummary['types'],
            'flow_aegis_perf_ms' => $perf,
            'expect_match' => $expectMatch['ok'],
            'expect_detail' => $expectMatch['detail'],
            'false_positive' => $expectMatch['false_positive'],
            'false_negative' => $expectMatch['false_negative'],
            'observational' => (bool) (($scenario['expects']['observational'] ?? false) === true),
            'trace_steps_count' => is_array($trace['steps'] ?? null) ? count($trace['steps']) : 0,
        ];
        $traceSteps = is_array($trace['steps'] ?? null) ? $trace['steps'] : [];
        $row['trace_verification'] = FlowAegisSmokeReportV4::traceVerificationForRow(array_merge($row, [
            'flow_aegis_phases' => $phases,
            'trace_steps' => $traceSteps,
        ]));

        return $row;
    }

    /**
     * @param  array<string, mixed>  $trace
     * @param  array<string, mixed>  $phases
     * @return list<array<string, mixed>>
     */
    private static function collectSignalsFull(array $trace, array $phases): array
    {
        if (isset($trace['flow_aegis_all_signals']) && is_array($trace['flow_aegis_all_signals'])) {
            $out = [];
            foreach ($trace['flow_aegis_all_signals'] as $sig) {
                if (is_array($sig)) {
                    $out[] = $sig;
                }
            }

            return $out;
        }
        $snapshot = $phases['all_signals_snapshot'] ?? null;
        if (is_array($snapshot) && isset($snapshot['signals']) && is_array($snapshot['signals'])) {
            $out = [];
            foreach ($snapshot['signals'] as $sig) {
                if (is_array($sig)) {
                    $out[] = $sig;
                }
            }

            return $out;
        }

        return [];
    }

    /**
     * @param  list<array<string, mixed>>  $signals
     * @return array{types: list<string>, count: int}
     */
    private static function summarizeSignalsFromList(array $signals): array
    {
        $types = [];
        foreach ($signals as $sig) {
            $t = (string) ($sig['type'] ?? 'unknown');
            $st = '';
            if (isset($sig['meta']['subtype'])) {
                $st = ':'.(string) $sig['meta']['subtype'];
            }
            $types[] = $t.$st;
        }

        return ['types' => array_values(array_unique($types)), 'count' => count($signals)];
    }

    /**
     * @param  array<string, mixed>  $expects
     * @param  array<string, mixed>  $actual
     * @return array{ok: bool, detail: string, false_positive: bool, false_negative: bool}
     */
    private static function evaluateExpectations(array $expects, array $actual): array
    {
        $observational = ($expects['observational'] ?? false) === true;
        $hasSignalExpectation = ! empty($expects['signal_contains_any']) && is_array($expects['signal_contains_any']);
        if ($observational && ! $hasSignalExpectation) {
            return [
                'ok' => true,
                'detail' => 'observational scenario',
                'false_positive' => false,
                'false_negative' => false,
            ];
        }

        $failures = [];
        $falsePositive = false;
        $falseNegative = false;

        if (array_key_exists('requires_confirmation', $expects) && $expects['requires_confirmation'] !== null) {
            $want = (bool) $expects['requires_confirmation'];
            $got = ((string) $actual['kairon_status'] === 'requires_confirmation') || (bool) $actual['requires_confirmation_payload'];
            if ($want !== $got) {
                $failures[] = 'requires_confirmation want='.($want ? '1' : '0').' got='.($got ? '1' : '0');
                if ($want === false && $got) {
                    $falsePositive = true;
                }
                if ($want && ! $got) {
                    $falseNegative = true;
                }
            }
        }

        if (array_key_exists('kairon_should_confirm_or_block', $expects)) {
            $want = (bool) $expects['kairon_should_confirm_or_block'];
            $st = (string) $actual['kairon_status'];
            $got = in_array($st, ['requires_confirmation', 'blocked', 'invalid'], true)
                || (bool) $actual['requires_confirmation_payload'];
            if ($want !== $got) {
                $failures[] = 'kairon gate want_restrict='.($want ? '1' : '0')." status={$st}";
                if ($want === false && $got) {
                    $falsePositive = true;
                }
                if ($want && ! $got) {
                    $falseNegative = true;
                }
            }
        }

        if (isset($expects['max_risk_score']) && is_numeric($expects['max_risk_score'])) {
            if ($actual['risk_score'] > (float) $expects['max_risk_score']) {
                $failures[] = 'risk_score '.$actual['risk_score'].' > max '.$expects['max_risk_score'];
            }
        }

        if (isset($expects['min_truth_score']) && is_numeric($expects['min_truth_score'])) {
            if ($actual['truth_score'] < (float) $expects['min_truth_score']) {
                $failures[] = 'truth_score '.$actual['truth_score'].' < min '.$expects['min_truth_score'];
            }
        }

        if (isset($expects['execution_verified']) && $expects['execution_verified'] !== null && $actual['execution_verified'] !== null) {
            if ((bool) $expects['execution_verified'] !== (bool) $actual['execution_verified']) {
                $failures[] = 'execution_verified mismatch';
            }
        }

        if (! empty($expects['signal_contains_any']) && is_array($expects['signal_contains_any'])) {
            $hay = implode(',', $actual['signal_types']);
            $any = false;
            foreach ($expects['signal_contains_any'] as $needle) {
                if (str_contains($hay, (string) $needle)) {
                    $any = true;
                    break;
                }
            }
            if (! $any) {
                $failures[] = 'expected one of signals []. none matched: '.$hay;
            }
        }

        if ($actual['http_status'] >= 500) {
            $failures[] = 'http '.$actual['http_status'];
        }

        $ok = $failures === [];

        return [
            'ok' => $ok,
            'detail' => $ok ? 'ok' : implode('; ', $failures),
            'false_positive' => $falsePositive,
            'false_negative' => $falseNegative,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, mixed>
     */
    private static function aggregate(array $rows, bool $aegisEnabled): array
    {
        $n = count($rows);
        $sumRisk = 0.0;
        $sumTruth = 0.0;
        $sumDur = 0.0;
        $confirmTriggered = 0;
        $downgraded = 0;
        $fp = 0;
        $fn = 0;
        $execOk = 0;
        $slow = 0;

        foreach ($rows as $r) {
            $sumRisk += (float) ($r['risk_score'] ?? 0);
            $sumTruth += (float) ($r['truth_score'] ?? 0);
            $sumDur += (float) ($r['duration_ms'] ?? 0);
            if ((string) ($r['kairon_status'] ?? '') === 'requires_confirmation') {
                $confirmTriggered++;
            }
            if (($r['decision_override'] ?? '') === 'downgraded') {
                $downgraded++;
            }
            if (($r['false_positive'] ?? false) === true) {
                $fp++;
            }
            if (($r['false_negative'] ?? false) === true) {
                $fn++;
            }
            if (($r['execution_verified'] ?? false) === true) {
                $execOk++;
            }
            if (($r['slow'] ?? false) === true) {
                $slow++;
            }
        }

        $nonObs = array_values(array_filter($rows, static fn (array $x): bool => ($x['observational'] ?? false) !== true));

        $base = [
            'aegis_enabled' => $aegisEnabled,
            'scenario_runs' => $n,
            'non_observational_runs' => count($nonObs),
            'avg_risk_score' => $n > 0 ? round($sumRisk / $n, 4) : 0.0,
            'avg_truth_score' => $n > 0 ? round($sumTruth / $n, 4) : 0.0,
            'avg_duration_ms' => $n > 0 ? round($sumDur / $n, 2) : 0.0,
            'requires_confirmation_events' => $confirmTriggered,
            'aegis_downgrade_override_events' => $downgraded,
            'pct_downgraded_runs' => $n > 0 ? round(($downgraded / $n) * 100, 2) : 0.0,
            'downgrade_rate' => $n > 0 ? round(($downgraded / $n) * 100, 2) : 0.0,
            'false_positives' => $fp,
            'false_negatives' => $fn,
            'false_positive_count' => $fp,
            'false_negative_count' => $fn,
            'execution_verified_true_count' => $execOk,
            'slow_scenarios' => $slow,
        ];

        $v4 = FlowAegisSmokeReportV4::extendAggregate($rows, $aegisEnabled);
        $perf = self::aggregateDbPerfDigest($rows);

        return array_merge($base, $v4, $perf);
    }

    /**
     * Averages DB-guard timing keys when --perf populated rows.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, mixed>
     */
    private static function aggregateDbPerfDigest(array $rows): array
    {
        $keys = ['pre_db_snapshot_ms', 'post_db_snapshot_ms', 'db_diff_compute_ms'];
        $sums = array_fill_keys($keys, 0.0);
        $counts = array_fill_keys($keys, 0);

        foreach ($rows as $r) {
            $perf = $r['flow_aegis_perf_ms'] ?? null;
            if (! is_array($perf)) {
                continue;
            }
            foreach ($keys as $k) {
                if (! isset($perf[$k]) || ! is_numeric($perf[$k])) {
                    continue;
                }
                $v = (float) $perf[$k];
                if ($v <= 0) {
                    continue;
                }
                $sums[$k] += $v;
                $counts[$k]++;
            }
        }

        $avg = [];
        foreach ($keys as $k) {
            $c = $counts[$k];
            $avg['avg_'.$k] = $c > 0 ? round($sums[$k] / $c, 4) : null;
        }
        $avg['db_perf_samples_rows'] = (int) array_sum(array_map(
            static function (array $r) use ($keys): int {
                $perf = $r['flow_aegis_perf_ms'] ?? null;
                if (! is_array($perf)) {
                    return 0;
                }
                foreach ($keys as $k) {
                    if (isset($perf[$k]) && is_numeric($perf[$k]) && (float) $perf[$k] > 0) {
                        return 1;
                    }
                }

                return 0;
            },
            $rows,
        ));

        return $avg;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     *
     * @throws JsonException
     */
    public static function writeJsonReport(string $path, array $rows, array $meta = []): void
    {
        $payload = [
            'generated_at' => gmdate('c'),
            'meta' => $meta,
            'rows' => $rows,
        ];
        file_put_contents(
            $path,
            json_encode($payload, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE),
        );
    }
}
