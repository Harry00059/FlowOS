<?php

declare(strict_types=1);

namespace App\Services\FlowCrew;

/**
 * Advisory integrity assessment for a FlowCrew execution (v1: no hard blocks).
 *
 * @phpstan-type TruthAssessment 'aligned'|'drifted'|'unclear'
 * @phpstan-type RiskLevel 'low'|'medium'|'high'
 * @phpstan-type DecisionOverride 'none'|'downgraded'
 */
final class FlowAegisResult
{
    public const TRUTH_ALIGNED = 'aligned';

    public const TRUTH_DRIFTED = 'drifted';

    public const TRUTH_UNCLEAR = 'unclear';

    public const RISK_LOW = 'low';

    public const RISK_MEDIUM = 'medium';

    public const RISK_HIGH = 'high';

    public const OVERRIDE_NONE = 'none';

    public const OVERRIDE_DOWNGRADED = 'downgraded';

    /**
     * @param  list<string>  $anomalies
     */
    public function __construct(
        public readonly string $truthAssessment,
        public readonly string $riskLevel,
        public readonly string $decisionOverride,
        public readonly array $anomalies,
        public readonly bool $executionVerified,
        public readonly ?float $driftScore = null,
        public readonly ?float $ambiguityScore = null,
        public readonly ?float $confidenceGap = null,
        public readonly ?float $riskScore = null,
        public readonly ?float $truthScore = null,
        /** @var array{db_verified: int, execution_verified: int, outcome_aligned?: int}|null */
        public readonly ?array $truthBreakdown = null,
    ) {}

    /**
     * @return array{
     *     truth_assessment: string,
     *     risk_level: string,
     *     decision_override: string,
     *     anomalies: list<string>,
     *     execution_verified: bool,
     *     drift_score: float|null,
     *     ambiguity_score: float|null,
     *     confidence_gap: float|null,
     *     risk_score: float|null,
     *     truth_score: float|null,
     *     truth: array{db_verified: int, execution_verified: int, outcome_aligned?: int}|null
     * }
     */
    public function toArray(): array
    {
        return [
            'truth_assessment' => $this->truthAssessment,
            'risk_level' => $this->riskLevel,
            'decision_override' => $this->decisionOverride,
            'anomalies' => array_values($this->anomalies),
            'execution_verified' => $this->executionVerified,
            'drift_score' => $this->driftScore,
            'ambiguity_score' => $this->ambiguityScore,
            'confidence_gap' => $this->confidenceGap,
            'risk_score' => $this->riskScore,
            'truth_score' => $this->truthScore,
            'truth' => $this->truthBreakdown,
        ];
    }
}
