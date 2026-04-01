<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Employee;
use App\Support\Smoke\FlowAegisSmokeReportV4;
use App\Support\Smoke\FlowAegisSmokeRunner;
use Illuminate\Console\Command;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\File;
use JsonException;

final class FlowAegisSmokeCommand extends Command
{
    protected $signature = 'flow:aegis-smoke
                            {--user= : Employee id (defaults to first row)}
                            {--compare : Run with FlowAegis enabled then disabled and summarize delta}
                            {--perf : Record DB snapshot / diff timings on trace}
                            {--output= : JSON report path (default: storage/logs/flow_aegis_smoke.json)}';

    protected $description = 'System validation: FlowAegis behavior, trace visibility, role matrix, optional before/after (enabled vs disabled).';

    public function handle(FlowAegisSmokeRunner $runner): int
    {
        try {
            $userOpt = $this->option('user');
            $employee = null;
            if ($userOpt !== null && trim((string) $userOpt) !== '') {
                $employee = Employee::query()->find((int) $userOpt);
            }
            if (! $employee instanceof Employee) {
                $employee = Employee::query()->first();
            }
        } catch (QueryException $e) {
            $this->error('Database unreachable: '.$e->getMessage());

            return self::FAILURE;
        }

        if (! $employee instanceof Employee) {
            $this->error('No employee found. Seed employees or pass --user=<id>.');

            return self::FAILURE;
        }

        $this->info(sprintf('Employee id %d (%s)', (int) $employee->id, (string) ($employee->name ?? $employee->username ?? 'unknown')));

        $recordPerf = (bool) $this->option('perf');
        $path = (string) ($this->option('output') ?: storage_path('logs/flow_aegis_smoke.json'));

        try {
            if ($this->option('compare')) {
                $enabledRun = $runner->run($employee, true, $recordPerf);
                $disabledRun = $runner->run($employee, false, $recordPerf);

                $comparison = self::buildComparison($enabledRun['aggregate'], $disabledRun['aggregate']);
                $ratings = FlowAegisSmokeReportV4::behavioralRatings(
                    $enabledRun['rows'],
                    $enabledRun['aggregate'],
                    $comparison,
                );
                $overall = FlowAegisSmokeReportV4::overallSystemPass($enabledRun['aggregate']['v4_validation'] ?? null);
                $scenarioPassFail = FlowAegisSmokeReportV4::scenarioPassFail($enabledRun['rows']);
                $behavioralReport = [
                    'v4_version' => 4,
                    'overall_system' => $overall,
                    'scenario_pass_fail' => $scenarioPassFail,
                    'ratings_aegis_on' => $ratings,
                    'summary_text' => self::buildBehavioralSummaryText(
                        $overall,
                        $scenarioPassFail,
                        $ratings,
                        $comparison,
                        $enabledRun['aggregate'],
                    ),
                ];

                $payload = [
                    'generated_at' => gmdate('c'),
                    'v4_version' => 4,
                    'compare' => true,
                    'enabled' => $enabledRun,
                    'disabled' => $disabledRun,
                    'comparison' => $comparison,
                    'behavioral_report' => $behavioralReport,
                ];

                $this->printComparisonTable($enabledRun, $disabledRun, $comparison);
                $this->printBehavioralReport($behavioralReport, $comparison);
                File::ensureDirectoryExists(dirname($path));
                file_put_contents(
                    $path,
                    json_encode($payload, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE),
                );
                $this->info('Wrote '.$path);
            } else {
                $run = $runner->run($employee, (bool) config('flowaegis.enabled', true), $recordPerf);
                $this->printSingleRunSummary($run);
                File::ensureDirectoryExists(dirname($path));
                $meta = [
                    'aegis_enabled' => $run['aegis_enabled'],
                    'v4_version' => 4,
                    'aggregate' => $run['aggregate'],
                ];
                if ($run['aegis_enabled']) {
                    $meta['behavioral_report'] = [
                        'overall_system' => FlowAegisSmokeReportV4::overallSystemPass($run['aggregate']['v4_validation'] ?? null),
                        'scenario_pass_fail' => FlowAegisSmokeReportV4::scenarioPassFail($run['rows']),
                    ];
                }
                FlowAegisSmokeRunner::writeJsonReport($path, $run['rows'], $meta);
                $this->info('Wrote '.$path);
            }
        } catch (JsonException $e) {
            $this->error('JSON error: '.$e->getMessage());

            return self::FAILURE;
        } finally {
            Config::set('flowaegis.smoke_capture', false);
            Config::set('flowaegis.record_performance', false);
            Config::set('flowaegis.enabled', true);
        }

        return self::SUCCESS;
    }

    /**
     * @param  array<string, mixed>  $aggOn
     * @param  array<string, mixed>  $aggOff
     * @return array<string, mixed>
     */
    private static function buildComparison(array $aggOn, array $aggOff): array
    {
        $avgOn = (float) ($aggOn['avg_duration_ms'] ?? 0);
        $avgOff = (float) ($aggOff['avg_duration_ms'] ?? 0);
        $overheadPct = $avgOff > 0 ? round((($avgOn - $avgOff) / $avgOff) * 100, 2) : ($avgOn > 0 ? 100.0 : 0.0);

        return [
            'avg_duration_ms_aegis_on' => $avgOn,
            'avg_duration_ms_aegis_off' => $avgOff,
            'latency_overhead_percent_vs_off' => $overheadPct,
            'requires_confirmation_delta_on_minus_off' => (int) ($aggOn['requires_confirmation_events'] ?? 0)
                - (int) ($aggOff['requires_confirmation_events'] ?? 0),
            'aegis_downgrade_override_delta_on_minus_off' => (int) ($aggOn['aegis_downgrade_override_events'] ?? 0)
                - (int) ($aggOff['aegis_downgrade_override_events'] ?? 0),
            'false_positives_aegis_on' => (int) ($aggOn['false_positives'] ?? 0),
            'false_positives_aegis_off' => (int) ($aggOff['false_positives'] ?? 0),
            'false_positive_count_on' => (int) ($aggOn['false_positive_count'] ?? $aggOn['false_positives'] ?? 0),
            'false_positive_count_off' => (int) ($aggOff['false_positive_count'] ?? $aggOff['false_positives'] ?? 0),
            'false_negative_count_on' => (int) ($aggOn['false_negative_count'] ?? $aggOn['false_negatives'] ?? 0),
            'false_negative_count_off' => (int) ($aggOff['false_negative_count'] ?? $aggOff['false_negatives'] ?? 0),
            'avg_risk_score_on' => (float) ($aggOn['avg_risk_score'] ?? 0),
            'avg_risk_score_off' => (float) ($aggOff['avg_risk_score'] ?? 0),
            'avg_truth_score_on' => (float) ($aggOn['avg_truth_score'] ?? 0),
            'avg_truth_score_off' => (float) ($aggOff['avg_truth_score'] ?? 0),
            'pct_downgraded_runs_on' => (float) ($aggOn['pct_downgraded_runs'] ?? 0),
            'pct_downgraded_runs_off' => (float) ($aggOff['pct_downgraded_runs'] ?? 0),
            'high_risk_scenarios_downgraded_on' => (int) ($aggOn['high_risk_scenarios_downgraded'] ?? 0),
            'high_risk_scenarios_downgraded_off' => (int) ($aggOff['high_risk_scenarios_downgraded'] ?? 0),
            'total_signals_on' => (int) ($aggOn['total_signals'] ?? 0),
            'total_signals_off' => (int) ($aggOff['total_signals'] ?? 0),
            'avg_signal_count_on' => (float) ($aggOn['avg_signal_count'] ?? 0),
            'avg_signal_count_off' => (float) ($aggOff['avg_signal_count'] ?? 0),
        ];
    }

    /**
     * @param  array{rows: list<array<string, mixed>>, aggregate: array<string, mixed>}  $enabledRun
     * @param  array{rows: list<array<string, mixed>>, aggregate: array<string, mixed>}  $disabledRun
     * @param  array<string, mixed>  $comparison
     */
    private function printComparisonTable(array $enabledRun, array $disabledRun, array $comparison): void
    {
        $ae = $enabledRun['aggregate'];
        $ad = $disabledRun['aggregate'];
        $this->table(
            ['Metric', 'Aegis ON', 'Aegis OFF'],
            [
                ['Avg duration (ms)', $ae['avg_duration_ms'] ?? '', $ad['avg_duration_ms'] ?? ''],
                ['Avg risk_score', $ae['avg_risk_score'] ?? '', $ad['avg_risk_score'] ?? ''],
                ['Avg truth_score', $ae['avg_truth_score'] ?? '', $ad['avg_truth_score'] ?? ''],
                ['requires_confirmation_events', $ae['requires_confirmation_events'] ?? '', $ad['requires_confirmation_events'] ?? ''],
                ['aegis_downgrade_override_events', $ae['aegis_downgrade_override_events'] ?? '', $ad['aegis_downgrade_override_events'] ?? ''],
                ['pct_downgraded_runs (%)', $ae['pct_downgraded_runs'] ?? '', $ad['pct_downgraded_runs'] ?? ''],
                ['high_risk_scenarios_downgraded', $ae['high_risk_scenarios_downgraded'] ?? '', $ad['high_risk_scenarios_downgraded'] ?? ''],
                ['total_signals', $ae['total_signals'] ?? '', $ad['total_signals'] ?? ''],
                ['avg_signal_count', $ae['avg_signal_count'] ?? '', $ad['avg_signal_count'] ?? ''],
                ['False positives (expectations)', $ae['false_positives'] ?? '', $ad['false_positives'] ?? ''],
                ['False negatives (expectations)', $ae['false_negatives'] ?? '', $ad['false_negatives'] ?? ''],
                ['Slow scenarios', $ae['slow_scenarios'] ?? '', $ad['slow_scenarios'] ?? ''],
            ],
        );
        $this->line('Latency overhead vs OFF: '.($comparison['latency_overhead_percent_vs_off'] ?? 'n/a').'%');
        $this->line('Confirmation delta (ON − OFF): '.($comparison['requires_confirmation_delta_on_minus_off'] ?? 'n/a'));
        $this->line('Downgrade override delta (ON − OFF): '.($comparison['aegis_downgrade_override_delta_on_minus_off'] ?? 'n/a'));
    }

    /**
     * @param  array<string, mixed>  $behavioralReport
     * @param  array<string, mixed>  $comparison
     */
    private function printBehavioralReport(array $behavioralReport, array $comparison): void
    {
        $this->newLine();
        $this->info('FlowAegis Smoke V4 — Behavioral report (Aegis ON)');
        $this->line('Overall: '.($behavioralReport['overall_system'] ?? 'n/a'));
        foreach ($behavioralReport['scenario_pass_fail'] ?? [] as $sf) {
            $pass = ($sf['pass'] ?? false) ? 'PASS' : 'FAIL';
            $rule = (string) ($sf['rule'] ?? '');
            $role = (string) ($sf['role'] ?? '');
            $sev = (string) ($sf['severity'] ?? '');
            $this->line(sprintf('  [%s] %s (%s) %s', $pass, $rule, $role, $sev));
            if (! empty($sf['failures'])) {
                $this->line('      '.implode('; ', $sf['failures']));
            }
        }
        $ratings = $behavioralReport['ratings_aegis_on'] ?? [];
        if ($ratings !== []) {
            $this->newLine();
            $this->line('Ratings (0–100, high|medium|low):');
            foreach ($ratings as $k => $block) {
                if (! is_array($block)) {
                    continue;
                }
                $this->line(sprintf(
                    '  %s: score=%s rating=%s — %s',
                    $k,
                    (string) ($block['score_0_100'] ?? ''),
                    (string) ($block['rating'] ?? ''),
                    (string) ($block['notes'] ?? ''),
                ));
            }
        }
        $this->newLine();
        $this->line(trim((string) ($behavioralReport['summary_text'] ?? '')));
        $this->line('Comparison: overhead % = '.($comparison['latency_overhead_percent_vs_off'] ?? 'n/a'));
    }

    /**
     * @param  array<string, mixed>  $ratings
     * @param  array<string, mixed>  $comparison
     * @param  array<string, mixed>  $aggregateOn
     */
    private static function buildBehavioralSummaryText(
        string $overall,
        array $scenarioPassFail,
        array $ratings,
        array $comparison,
        array $aggregateOn,
    ): string {
        $lines = [
            'FlowAegis V4 behavioral validation (Aegis ON run)',
            'Overall system: '.$overall,
        ];
        $failN = count(array_filter($scenarioPassFail, static fn (array $x): bool => ($x['pass'] ?? false) === false));
        $lines[] = 'Scenario rules evaluated: '.count($scenarioPassFail).'; failed: '.$failN;
        $lines[] = sprintf(
            'Enforcement: downgrade_rate=%s%%, high_risk_downgraded=%d, requires_confirmation_events=%d',
            (string) ($aggregateOn['downgrade_rate'] ?? $aggregateOn['pct_downgraded_runs'] ?? 0),
            (int) ($aggregateOn['high_risk_scenarios_downgraded'] ?? 0),
            (int) ($aggregateOn['requires_confirmation_events'] ?? 0),
        );
        $lines[] = sprintf(
            'Signals: total=%d avg_per_run=%s',
            (int) ($aggregateOn['total_signals'] ?? 0),
            (string) ($aggregateOn['avg_signal_count'] ?? 0),
        );
        $tv = $aggregateOn['trace_verification_summary'] ?? [];
        if ($tv !== []) {
            $lines[] = sprintf(
                'Trace checks (Aegis ON): %d/%d passed (steps>0, begin, scoring, finalize)',
                (int) ($tv['runs_pass_trace_checks_aegis_on_only'] ?? $tv['runs_pass_trace_checks'] ?? 0),
                (int) ($tv['runs_total_aegis_on'] ?? $tv['runs_total'] ?? 0),
            );
        }
        foreach ($ratings as $label => $block) {
            if (! is_array($block)) {
                continue;
            }
            $lines[] = sprintf(
                '%s: %s (%s)',
                $label,
                (string) ($block['rating'] ?? ''),
                (string) ($block['score_0_100'] ?? ''),
            );
        }
        $lines[] = 'Performance vs OFF: overhead '.($comparison['latency_overhead_percent_vs_off'] ?? 'n/a').'% '
            .'(avg ON '.($comparison['avg_duration_ms_aegis_on'] ?? '').' ms vs OFF '
            .($comparison['avg_duration_ms_aegis_off'] ?? '').' ms)';
        $db = $aggregateOn['avg_pre_db_snapshot_ms'] ?? null;
        if ($db !== null) {
            $lines[] = 'DB guard (avg pre_db_snapshot_ms when --perf): '.(string) $db;
        }

        return implode("\n", $lines);
    }

    /**
     * @param  array{rows: list<array<string, mixed>>, aggregate: array<string, mixed>, aegis_enabled: bool}  $run
     */
    private function printSingleRunSummary(array $run): void
    {
        $a = $run['aggregate'];
        $this->line('Aegis enabled: '.($run['aegis_enabled'] ? 'yes' : 'no'));
        $this->line(sprintf(
            'Runs: %d | avg risk: %.4f | avg truth: %.4f | avg ms: %.2f | confirmations: %d | downgrades: %d | FP: %d | FN: %d | slow: %d',
            (int) ($a['scenario_runs'] ?? 0),
            (float) ($a['avg_risk_score'] ?? 0),
            (float) ($a['avg_truth_score'] ?? 0),
            (float) ($a['avg_duration_ms'] ?? 0),
            (int) ($a['requires_confirmation_events'] ?? 0),
            (int) ($a['aegis_downgrade_override_events'] ?? 0),
            (int) ($a['false_positives'] ?? 0),
            (int) ($a['false_negatives'] ?? 0),
            (int) ($a['slow_scenarios'] ?? 0),
        ));
    }
}
