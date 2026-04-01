<?php

declare(strict_types=1);

namespace App\Services\FlowCrew\FlowAegis;

use App\Services\FlowCrew\FlowAegisBuffer;
use App\Services\FlowCrew\FlowAegisResult;

/**
 * Lyra-ready: swap weights/thresholds via config later. Pure functions from signals → scores.
 */
final class FlowAegisScoringEngine
{
    private const WEIGHT_HIGH = 0.4;

    private const WEIGHT_MEDIUM = 0.2;

    private const WEIGHT_LOW = 0.1;

    /**
     * Fixed per-signal bucket weights (full contribution each firing; summed then clamped to 1.0 per bucket).
     *
     * @var array<string, array{risk?: float, ambiguity?: float, drift?: float}>
     */
    private const CALIBRATED_BUCKET_WEIGHTS = [
        'high_impact_action' => ['risk' => 0.5],
        'confidence_gap_large' => ['risk' => 0.3],
        'missing_entity_post_iona' => ['ambiguity' => 0.4, 'risk' => 0.4],
        'entity_resolver_pending' => ['ambiguity' => 0.3, 'risk' => 0.3],
        'vague_reference' => ['ambiguity' => 0.3, 'risk' => 0.3],
    ];

    /** Downgrade if risk from governance signals is at/above this. */
    public const THRESHOLD_DOWNGRADE_RISK = 0.35;

    /** Downgrade if ambiguity aggregate is high. */
    public const THRESHOLD_DOWNGRADE_AMBIGUITY = 0.3;

    /**
     * When a signal feeds both risk and ambiguity buckets, sum can cross the bar before either alone does
     * (target: ambiguous phrasing ≳0.4 “combined exposure” via 0.3+0.3 stacks).
     */
    public const THRESHOLD_DOWNGRADE_STACKED_RISK_AMBIGUITY = 0.55;

    private const DRIFT_TRUTH_THRESHOLD = 0.35;

    private const AMBIGUITY_UNCLEAR_THRESHOLD = 0.55;

    /** Explicit Kairon downgrade: standard confirmation. */
    public const THRESHOLD_RISK_CONFIRM = 0.35;

    /** High-risk tier: stronger confirmation messaging. */
    public const THRESHOLD_RISK_STRONG = 0.5;

    /**
     * @param  list<FlowAegisSignal>  $signals
     * @return array{
     *     risk_score: float,
     *     ambiguity_score: float,
     *     drift_score: float,
     *     truth_assessment: string,
     *     risk_level: string
     * }
     */
    public static function aggregate(array $signals): array
    {
        $risk = 0.0;
        $ambiguity = 0.0;
        $drift = 0.0;

        foreach ($signals as $signal) {
            if (isset(self::CALIBRATED_BUCKET_WEIGHTS[$signal->type])) {
                foreach (self::CALIBRATED_BUCKET_WEIGHTS[$signal->type] as $bucket => $wt) {
                    $delta = max(0.0, (float) $wt);
                    match ($bucket) {
                        'risk' => $risk += $delta,
                        'ambiguity' => $ambiguity += $delta,
                        'drift' => $drift += $delta,
                    };
                }

                continue;
            }

            $w = self::severityWeight($signal->severity) * max(0.0, min(1.0, $signal->confidence));
            foreach (self::bucketsForType($signal->type) as $bucket) {
                match ($bucket) {
                    'risk' => $risk += $w,
                    'ambiguity' => $ambiguity += $w,
                    'drift' => $drift += $w,
                };
            }
        }

        $risk = min(1.0, $risk);
        $ambiguity = min(1.0, $ambiguity);
        $drift = min(1.0, $drift);

        $truth = self::truthFromScores($signals, $ambiguity, $drift);
        $riskLevel = self::riskLevelFromScores($risk, $ambiguity, $drift);

        return [
            'risk_score' => $risk,
            'ambiguity_score' => $ambiguity,
            'drift_score' => $drift,
            'truth_assessment' => $truth,
            'risk_level' => $riskLevel,
        ];
    }

    /**
     * @return list<'risk'|'ambiguity'|'drift'>
     */
    /**
     * @return list<'risk'|'ambiguity'|'drift'>
     */
    private static function truthBucketsForSignalType(string $type): array
    {
        if (isset(self::CALIBRATED_BUCKET_WEIGHTS[$type])) {
            $out = [];
            foreach (array_keys(self::CALIBRATED_BUCKET_WEIGHTS[$type]) as $key) {
                if ($key === 'risk' || $key === 'ambiguity' || $key === 'drift') {
                    $out[] = $key;
                }
            }

            return $out;
        }

        return self::bucketsForType($type);
    }

    private static function bucketsForType(string $type): array
    {
        return match ($type) {
            'ambiguous_entity' => ['ambiguity'],
            'contradiction' => ['ambiguity', 'risk'],
            'drift_intent' => ['drift', 'risk'],
            'low_post_iona_confidence' => ['risk', 'ambiguity'],
            'low_legacy_intent_confidence' => ['risk'],
            'execution_mismatch' => ['risk'],
            'db_entity_missing', 'db_write_mismatch' => ['risk'],
            'db_invalid_transition' => ['risk'],
            'economic_anomaly' => ['risk'],
            'financial_inconsistency' => ['risk'],
            'truth_violation' => ['risk', 'drift'],
            default => ['risk'],
        };
    }

    private static function severityWeight(string $severity): float
    {
        return match ($severity) {
            FlowAegisSignal::SEVERITY_HIGH => self::WEIGHT_HIGH,
            FlowAegisSignal::SEVERITY_MEDIUM => self::WEIGHT_MEDIUM,
            default => self::WEIGHT_LOW,
        };
    }

    /**
     * @param  list<FlowAegisSignal>  $signals
     */
    private static function truthFromScores(array $signals, float $ambiguity, float $drift): string
    {
        foreach ($signals as $s) {
            if ($s->type === 'contradiction' && $s->severity === FlowAegisSignal::SEVERITY_HIGH) {
                return FlowAegisResult::TRUTH_UNCLEAR;
            }
            if ($s->type === 'truth_violation' && $s->severity === FlowAegisSignal::SEVERITY_HIGH) {
                return FlowAegisResult::TRUTH_UNCLEAR;
            }
        }
        if ($ambiguity >= self::AMBIGUITY_UNCLEAR_THRESHOLD) {
            return FlowAegisResult::TRUTH_UNCLEAR;
        }
        if ($drift >= self::DRIFT_TRUTH_THRESHOLD) {
            return FlowAegisResult::TRUTH_DRIFTED;
        }
        if ($ambiguity >= 0.45) {
            return FlowAegisResult::TRUTH_DRIFTED;
        }

        return FlowAegisResult::TRUTH_ALIGNED;
    }

    private static function riskLevelFromScores(float $risk, float $ambiguity, float $drift): string
    {
        if ($risk >= 0.5 || $drift >= 0.55) {
            return FlowAegisResult::RISK_HIGH;
        }
        if ($risk >= 0.25 || $ambiguity >= 0.35 || $drift >= self::DRIFT_TRUTH_THRESHOLD) {
            return FlowAegisResult::RISK_MEDIUM;
        }

        return FlowAegisResult::RISK_LOW;
    }

    public static function shouldDowngrade(float $riskScore, float $ambiguityScore): bool
    {
        return $riskScore >= self::THRESHOLD_DOWNGRADE_RISK
            || $ambiguityScore >= self::THRESHOLD_DOWNGRADE_AMBIGUITY
            || ($riskScore + $ambiguityScore) >= self::THRESHOLD_DOWNGRADE_STACKED_RISK_AMBIGUITY;
    }

    /**
     * @param  list<FlowAegisSignal>  $signals
     */
    public static function hasHighSeverityEconomicAnomaly(array $signals): bool
    {
        foreach ($signals as $s) {
            if ($s->type === 'economic_anomaly' && $s->severity === FlowAegisSignal::SEVERITY_HIGH) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<FlowAegisSignal>  $signals
     */
    public static function hasHighSeverityTruthViolation(array $signals): bool
    {
        foreach ($signals as $s) {
            if ($s->type === 'truth_violation' && $s->severity === FlowAegisSignal::SEVERITY_HIGH) {
                return true;
            }
        }

        return false;
    }

    /**
     * Continuous truth score from detector/verification state (1.0 = clean).
     *
     * Starts at 1.0, then applies category penalties (clamped 0–1):
     * ambiguity bucket −0.2, drift bucket −0.3, confidence_gap_large −0.2 (once per request),
     * high_impact + missing entity −0.3, execution failure −0.5.
     *
     * @return array{truth_score: float, truth: array{db_verified: int, execution_verified: int, outcome_aligned: int}}
     */
    public static function truthScoreFromSignals(FlowAegisBuffer $b): array
    {
        $score = 1.0;
        $hasAmbiguityBucket = false;
        $hasDriftBucket = false;
        $hasConfidenceGapLarge = false;
        $hasHighImpact = false;
        $hasMissingEntity = false;

        foreach ($b->signals as $signal) {
            foreach (self::truthBucketsForSignalType($signal->type) as $bucket) {
                if ($bucket === 'ambiguity') {
                    $hasAmbiguityBucket = true;
                }
                if ($bucket === 'drift') {
                    $hasDriftBucket = true;
                }
            }
            if ($signal->type === 'high_impact_action') {
                $hasHighImpact = true;
            }
            if (in_array($signal->type, ['missing_entity_post_iona', 'entity_resolver_pending'], true)) {
                $hasMissingEntity = true;
            }
            if ($signal->type === 'confidence_gap_large') {
                $hasConfidenceGapLarge = true;
            }
        }

        if ($hasAmbiguityBucket) {
            $score -= 0.2;
        }
        if ($hasDriftBucket) {
            $score -= 0.3;
        }
        if ($hasConfidenceGapLarge) {
            $score -= 0.2;
        }
        if ($hasHighImpact && $hasMissingEntity) {
            $score -= 0.3;
        }
        if ($b->executionAttempted && $b->executionVerified === false) {
            $score -= 0.5;
        }

        $score = max(0.0, min(1.0, $score));

        $dbVerified = self::bufferDbVerifiedFinal($b);
        $outcomeOk = $b->expectedOutcomeViolations === [];
        $execComponent = $b->executionAttempted && $b->executionVerified === true;

        return [
            'truth_score' => $score,
            'truth' => [
                'db_verified' => $dbVerified ? 1 : 0,
                'execution_verified' => $execComponent ? 1 : 0,
                'outcome_aligned' => $outcomeOk ? 1 : 0,
            ],
        ];
    }

    public static function truthAssessmentFromScore(float $truthScore): string
    {
        if ($truthScore >= 0.85) {
            return FlowAegisResult::TRUTH_ALIGNED;
        }
        if ($truthScore >= 0.5) {
            return FlowAegisResult::TRUTH_DRIFTED;
        }

        return FlowAegisResult::TRUTH_UNCLEAR;
    }

    /**
     * @return array{truth_score: float, truth: array{db_verified: int, execution_verified: int, outcome_aligned: int}}
     */
    public static function truthFromBuffer(FlowAegisBuffer $b): array
    {
        return self::truthScoreFromSignals($b);
    }

    /**
     * @return array{truth: array{db_verified: int, execution_verified: int, outcome_aligned: int}, truth_score: float}
     */
    public static function truthMetaForBuffer(FlowAegisBuffer $b): array
    {
        $t = self::truthFromBuffer($b);

        return [
            'truth' => $t['truth'],
            'truth_score' => round($t['truth_score'], 4),
        ];
    }

    private static function bufferDbVerifiedFinal(FlowAegisBuffer $b): bool
    {
        if ($b->dbSnapshotAfter !== null && $b->dbDiff !== null) {
            $missing = $b->dbDiff['missing'] ?? false;
            $st = $b->dbSnapshotAfter['state'] ?? null;

            return ! $missing && is_array($st) && $st !== [];
        }

        if ($b->dbSnapshotBefore !== null) {
            $st = $b->dbSnapshotBefore['state'] ?? null;

            return is_array($st) && $st !== [];
        }

        return true;
    }

    /**
     * @param  list<FlowAegisSignal>  $signals
     */
    public static function shouldIntervene(float $riskScore, float $ambiguityScore, float $truthScore, array $signals): bool
    {
        if (self::shouldDowngrade($riskScore, $ambiguityScore)) {
            return true;
        }
        if ($truthScore < 0.5) {
            return true;
        }
        if (self::hasHighSeverityEconomicAnomaly($signals)) {
            return true;
        }
        if (self::hasHighSeverityTruthViolation($signals)) {
            return true;
        }

        return false;
    }

    /** Post-execution truth slice for advisory follow-up (post-guard signals may be present). */
    public static function shouldRecommendConfirmationAfterExecution(FlowAegisBuffer $b): bool
    {
        if (! $b->executionAttempted) {
            return self::hasHighSeverityTruthViolation($b->signals);
        }

        $t = self::truthFromBuffer($b);

        return $t['truth_score'] < 0.5 || self::hasHighSeverityTruthViolation($b->signals);
    }
}
