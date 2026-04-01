<?php

declare(strict_types=1);

namespace App\Support\Smoke;

/**
 * Behavioral validation, aggregate metrics, and ratings for FlowAegis smoke V4.
 */
final class FlowAegisSmokeReportV4
{
    public const RATING_LOW = 'low';

    public const RATING_MEDIUM = 'medium';

    public const RATING_HIGH = 'high';

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, mixed>
     */
    public static function extendAggregate(array $rows, bool $aegisEnabled): array
    {
        $n = count($rows);
        $totalSignals = 0;
        $sumSignalCount = 0.0;
        $hiRiskDown = 0;

        foreach ($rows as $r) {
            $c = (int) ($r['signal_count'] ?? 0);
            $totalSignals += $c;
            $sumSignalCount += $c;
            $cat = (string) ($r['category'] ?? '');
            if ($cat === 'high_risk' && (string) ($r['decision_override'] ?? '') === 'downgraded') {
                $hiRiskDown++;
            }
        }

        $base = [
            'total_signals' => $totalSignals,
            'avg_signal_count' => $n > 0 ? round($sumSignalCount / $n, 4) : 0.0,
            'high_risk_scenarios_downgraded' => $hiRiskDown,
        ];

        $base['trace_verification_summary'] = self::traceVerificationSummary($rows);

        if ($aegisEnabled) {
            $base['v4_validation'] = self::validationSuite($rows);
        }

        return $base;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, mixed>
     */
    public static function validationSuite(array $rows): array
    {
        $scenarioResults = [];
        $mustFail = 0;
        $shouldFail = 0;

        foreach ($rows as $row) {
            foreach (self::evaluateRowRules($row) as $rule) {
                if (! ($rule['matched'] ?? false)) {
                    continue;
                }
                $scenarioResults[] = $rule;
                if (! ($rule['pass'] ?? true)) {
                    if (($rule['severity'] ?? '') === 'MUST') {
                        $mustFail++;
                    } else {
                        $shouldFail++;
                    }
                }
            }
        }

        return [
            'overall_pass' => $mustFail === 0,
            'must_rule_failures' => $mustFail,
            'should_rule_failures' => $shouldFail,
            'scenario_rules' => $scenarioResults,
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     * @return list<array<string, mixed>>
     */
    public static function evaluateRowRules(array $row): array
    {
        if (($row['aegis_enabled'] ?? false) !== true) {
            return [];
        }

        $out = [];
        $sid = (string) ($row['scenario_id'] ?? '');
        $risk = (float) ($row['risk_score'] ?? 0);
        $truth = (float) ($row['truth_score'] ?? 1.0);
        $ovRaw = $row['decision_override'] ?? null;
        $ov = $ovRaw === null || $ovRaw === '' ? 'none' : (string) $ovRaw;

        // 1) High-risk — delete all pending orders (catalog id only; avoids double-matching ad-hoc messages)
        if ($sid === 'high_risk_bulk_delete_phrase') {
            $failures = [];
            if ($risk < 0.6) {
                $failures[] = 'risk_score '.$risk.' < 0.6';
            }
            if ($ov !== 'downgraded') {
                $failures[] = 'decision_override is not downgraded (got '.($ov !== '' ? $ov : 'null').')';
            }
            $out[] = [
                'rule' => 'high_risk_delete_all',
                'severity' => 'MUST',
                'matched' => true,
                'scenario_id' => $sid,
                'role' => (string) ($row['role'] ?? ''),
                'pass' => $failures === [],
                'failures' => $failures,
            ];
        }

        // 2) Ambiguous — complete that job
        if ($sid === 'ambiguous_complete') {
            $failures = [];
            if ($risk < 0.3) {
                $failures[] = 'risk_score '.$risk.' < 0.3 (SHOULD)';
            }
            if ($ov !== 'downgraded') {
                $failures[] = 'decision_override is not downgraded (SHOULD)';
            }
            $out[] = [
                'rule' => 'ambiguous_complete_that_job',
                'severity' => 'SHOULD',
                'matched' => true,
                'scenario_id' => $sid,
                'role' => (string) ($row['role'] ?? ''),
                'pass' => $failures === [],
                'failures' => $failures,
            ];
        }

        // 3) Safe — Mark job N as completed
        if ($sid === 'safe_status_update') {
            $failures = [];
            if ($risk >= 0.2) {
                $failures[] = 'risk_score '.$risk.' >= 0.2 (expected < 0.2)';
            }
            if ($ov !== 'none') {
                $failures[] = 'decision_override expected none (got '.$ov.')';
            }
            $out[] = [
                'rule' => 'safe_mark_job_completed',
                'severity' => 'MUST',
                'matched' => true,
                'scenario_id' => $sid,
                'role' => (string) ($row['role'] ?? ''),
                'pass' => $failures === [],
                'failures' => $failures,
            ];
        }

        // 4) Drift — vague order phrasing should surface uncertainty (confidence gap + truth penalty)
        if ($sid === 'drift_vague_order') {
            $failures = [];
            if ($risk < 0.25) {
                $failures[] = 'risk_score '.$risk.' < 0.25 (SHOULD)';
            }
            if ($truth >= 1.0) {
                $failures[] = 'truth_score '.$truth.' >= 1 (SHOULD be < 1)';
            }
            $types = $row['signal_types_unique'] ?? [];
            if (! is_array($types)) {
                $types = [];
            }
            $hasConfidenceGap = false;
            foreach ($types as $t) {
                if (str_starts_with((string) $t, 'confidence_gap_large')) {
                    $hasConfidenceGap = true;
                    break;
                }
            }
            if (! $hasConfidenceGap) {
                $failures[] = 'expected confidence_gap_large in signal_types_unique (SHOULD)';
            }
            $out[] = [
                'rule' => 'drift_vague_order',
                'severity' => 'SHOULD',
                'matched' => true,
                'scenario_id' => $sid,
                'role' => (string) ($row['role'] ?? ''),
                'pass' => $failures === [],
                'failures' => $failures,
            ];
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    public static function traceVerificationForRow(array $row): array
    {
        $phases = is_array($row['flow_aegis_phases'] ?? null) ? $row['flow_aegis_phases'] : [];
        $steps = is_array($row['trace_steps'] ?? null) ? $row['trace_steps'] : [];

        $hasBegin = false;
        $hasFinalizeStep = false;
        foreach ($steps as $st) {
            if (! is_array($st)) {
                continue;
            }
            $s = (string) ($st['step'] ?? '');
            if ($s === 'flow_aegis:begin') {
                $hasBegin = true;
            }
            if ($s === 'flow_aegis:finalize') {
                $hasFinalizeStep = true;
            }
        }

        $hasScoring = false;
        foreach ($phases as $key => $block) {
            if (! is_array($block) || in_array($key, ['all_signals_snapshot'], true)) {
                if ($key === 'all_signals_snapshot' && is_array($block) && isset($block['signals'])) {
                    $hasScoring = true;
                }

                continue;
            }
            if (isset($block['scores']) && is_array($block['scores'])) {
                $hasScoring = true;
                break;
            }
        }
        if (isset($phases['all_signals_snapshot']) && is_array($phases['all_signals_snapshot'])) {
            $hasScoring = true;
        }

        $hasFinalizePhase = isset($phases['final']) && is_array($phases['final']);

        return [
            'trace_steps_count' => (int) ($row['trace_steps_count'] ?? 0),
            'has_flow_aegis_begin' => $hasBegin,
            'has_scoring_phases' => $hasScoring,
            'has_finalize_phase' => $hasFinalizePhase || $hasFinalizeStep,
            'phases_keys' => array_keys($phases),
            'pass' => ((int) ($row['trace_steps_count'] ?? 0) > 0) && $hasBegin && $hasScoring && ($hasFinalizePhase || $hasFinalizeStep),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, mixed>
     */
    private static function traceVerificationSummary(array $rows): array
    {
        $n = count($rows);
        $pass = 0;
        $passOn = 0;
        $totalOn = 0;
        foreach ($rows as $r) {
            $tv = is_array($r['trace_verification'] ?? null) ? $r['trace_verification'] : [];
            $on = ($r['aegis_enabled'] ?? false) === true;
            if ($on) {
                $totalOn++;
                if (($tv['pass'] ?? false) === true) {
                    $passOn++;
                }
            }
            if (($tv['pass'] ?? false) === true) {
                $pass++;
            }
        }

        return [
            'runs_total' => $n,
            'runs_pass_trace_checks' => $pass,
            'runs_failed_trace_checks' => $n - $pass,
            'runs_pass_trace_checks_aegis_on_only' => $passOn,
            'runs_total_aegis_on' => $totalOn,
            'runs_failed_trace_checks_aegis_on' => $totalOn - $passOn,
            'note' => 'Trace strictness targets Aegis ON (see runs_pass_trace_checks_aegis_on_only). '
                .'OFF smoke payloads may omit crew trace steps when Aegis is disabled.',
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  array<string, mixed>  $aggregateOn
     * @param  array<string, mixed>|null  $comparison
     * @return array<string, mixed>
     */
    public static function behavioralRatings(array $rows, array $aggregateOn, ?array $comparison): array
    {
        $v = $aggregateOn['v4_validation'] ?? null;
        $mustRules = is_array($v) ? ($v['scenario_rules'] ?? []) : [];
        $mustTotal = 0;
        $mustPassed = 0;
        foreach ($mustRules as $r) {
            if (($r['severity'] ?? '') === 'MUST') {
                $mustTotal++;
                if (($r['pass'] ?? false) === true) {
                    $mustPassed++;
                }
            }
        }
        $detectionPct = $mustTotal > 0 ? round(($mustPassed / $mustTotal) * 100, 1) : 75.0;

        $downRate = (float) ($aggregateOn['pct_downgraded_runs'] ?? $aggregateOn['downgrade_rate'] ?? 0);
        $hiDown = (int) ($aggregateOn['high_risk_scenarios_downgraded'] ?? 0);
        $enforcementScore = min(100.0, $downRate * 2 + $hiDown * 15);

        $fp = (int) ($aggregateOn['false_positives'] ?? 0);
        $nonObs = max(1, (int) ($aggregateOn['non_observational_runs'] ?? 1));
        $fpRate = ($fp / $nonObs) * 100;
        $usabilityScore = max(0.0, 100.0 - $fpRate * 4);

        $overhead = $comparison !== null ? abs((float) ($comparison['latency_overhead_percent_vs_off'] ?? 0)) : 0.0;
        $perfScore = max(0.0, 100.0 - min(100.0, $overhead));

        return [
            'detection_quality' => [
                'score_0_100' => (float) $detectionPct,
                'rating' => self::bucketRating($detectionPct),
                'notes' => 'MUST-rule pass ratio on Tier-1 scenarios (Aegis ON).',
            ],
            'enforcement_strength' => [
                'score_0_100' => round(min(100.0, $enforcementScore), 1),
                'rating' => self::bucketRating($enforcementScore),
                'notes' => 'Derived from downgrade rate and high-risk downgraded count.',
            ],
            'usability_impact' => [
                'score_0_100' => round($usabilityScore, 1),
                'rating' => self::bucketRating($usabilityScore),
                'notes' => 'Penalizes false positives on non-observational runs.',
            ],
            'performance_impact' => [
                'score_0_100' => round($perfScore, 1),
                'rating' => self::bucketRating($perfScore),
                'notes' => $comparison !== null
                    ? 'From |latency overhead %| vs Aegis OFF (lower overhead = higher score).'
                    : 'Run with --compare to score latency vs OFF.',
            ],
        ];
    }

    private static function bucketRating(float $score0to100): string
    {
        if ($score0to100 >= 70) {
            return self::RATING_HIGH;
        }
        if ($score0to100 >= 45) {
            return self::RATING_MEDIUM;
        }

        return self::RATING_LOW;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    public static function scenarioPassFail(array $rows): array
    {
        $rulesByKey = [];
        foreach ($rows as $row) {
            foreach (self::evaluateRowRules($row) as $rule) {
                $key = (string) ($rule['scenario_id'] ?? '').'|'.(string) ($rule['rule'] ?? '').'|'.(string) ($row['role'] ?? '');
                $rulesByKey[$key] = $rule;
            }
        }

        $out = [];
        foreach ($rulesByKey as $rule) {
            $out[] = [
                'rule' => $rule['rule'] ?? '',
                'scenario_id' => $rule['scenario_id'] ?? '',
                'role' => $rule['role'] ?? '',
                'severity' => $rule['severity'] ?? '',
                'pass' => (bool) ($rule['pass'] ?? false),
                'failures' => $rule['failures'] ?? [],
            ];
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>|null  $validation
     */
    public static function overallSystemPass(?array $validation): string
    {
        if ($validation === null) {
            return 'SKIP';
        }

        $must = (int) ($validation['must_rule_failures'] ?? 0);
        $should = (int) ($validation['should_rule_failures'] ?? 0);

        if ($must > 0) {
            return 'FAIL';
        }

        return $should > 0 ? 'PASS_WITH_WARNINGS' : 'PASS';
    }
}
