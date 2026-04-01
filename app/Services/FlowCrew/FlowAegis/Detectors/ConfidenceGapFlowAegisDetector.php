<?php

declare(strict_types=1);

namespace App\Services\FlowCrew\FlowAegis\Detectors;

use App\Services\FlowCrew\FlowAegis\FlowAegisSignal;
use App\Services\FlowCrew\FlowCrewContext;
use App\Services\FlowCrew\FlowCrewTrace;

/**
 * Post-IONA confidence vs legacy (gap, low post-IONA), plus vague-mutation fallback for uncertainty truth scoring.
 */
final class ConfidenceGapFlowAegisDetector implements FlowAegisDetectorInterface
{
    /** Symmetric gap when both legacy and post-IONA confidences are known. */
    private const GAP_SYMMETRIC_SUSPICIOUS = 0.35;

    /** Minimum |post − legacy| when legacy is low/unknown and post-IONA confidence exists (PART 1). */
    private const GAP_ASYMMETRIC_MIN = 0.3;

    /** Legacy treated as "low or zero" for asymmetric gap (null counts as unknown → effective 0). */
    private const LEGACY_LOW_MAX = 0.45;

    private const POST_LOW = 0.55;

    /** Confidence scalar on fallback {@see self::fallbackVagueMutationGap} (PART 2). */
    private const FALLBACK_GAP_CONFIDENCE = 0.3;

    public function analyze(FlowCrewContext $context, FlowCrewTrace $trace): ?FlowAegisSignal
    {
        $legacyConf = isset($context->legacyIntent['confidence']) && is_numeric($context->legacyIntent['confidence'])
            ? (float) $context->legacyIntent['confidence']
            : null;

        $post = $trace->normalizedPostIona;
        $postConf = null;
        if ($post !== null && isset($post['confidence']) && is_numeric($post['confidence'])) {
            $postConf = (float) $post['confidence'];
        }

        $gapSignal = $this->resolveConfidenceGapLarge($legacyConf, $postConf);
        if ($gapSignal !== null) {
            return $gapSignal;
        }

        if ($this->shouldFallbackVagueMutationGap($context, $trace, $legacyConf, $postConf)) {
            return new FlowAegisSignal(
                'confidence_gap_large',
                FlowAegisSignal::SEVERITY_MEDIUM,
                self::FALLBACK_GAP_CONFIDENCE,
                'High uncertainty: vague or underspecified mutation with unresolved entity vs post-IONA confidence.',
                'post_iona',
                ['subtype' => 'vague_mutation_fallback'],
            );
        }

        if ($postConf !== null && $postConf < self::POST_LOW) {
            return new FlowAegisSignal(
                'low_post_iona_confidence',
                FlowAegisSignal::SEVERITY_MEDIUM,
                max(0.2, 1.0 - $postConf),
                'Post-IONA normalized confidence is below the safe band.',
                'post_iona',
            );
        }

        return null;
    }

    private function resolveConfidenceGapLarge(?float $legacyConf, ?float $postConf): ?FlowAegisSignal
    {
        if ($postConf === null || $postConf <= 0.0) {
            return null;
        }

        $legacyEffective = $legacyConf ?? 0.0;
        $legacyIsLowOrUnknown = $legacyConf === null || $legacyConf <= self::LEGACY_LOW_MAX;

        if ($legacyIsLowOrUnknown) {
            $gap = abs($postConf - $legacyEffective);
            if ($gap >= self::GAP_ASYMMETRIC_MIN) {
                return new FlowAegisSignal(
                    'confidence_gap_large',
                    FlowAegisSignal::SEVERITY_HIGH,
                    min(1.0, $gap),
                    sprintf(
                        'Large confidence gap with low/unknown legacy (legacy≈%.2f, post-IONA %.2f).',
                        $legacyEffective,
                        $postConf,
                    ),
                    'post_iona',
                    ['subtype' => 'asymmetric_low_legacy'],
                );
            }
        }

        if ($legacyConf !== null && $postConf !== null) {
            $gap = abs($legacyConf - $postConf);
            if ($gap >= self::GAP_SYMMETRIC_SUSPICIOUS) {
                return new FlowAegisSignal(
                    'confidence_gap_large',
                    FlowAegisSignal::SEVERITY_HIGH,
                    min(1.0, $gap),
                    sprintf('Large confidence gap between legacy (%.2f) and post-IONA (%.2f).', $legacyConf, $postConf),
                    'post_iona',
                    ['subtype' => 'symmetric'],
                );
            }
        }

        return null;
    }

    /**
     * PART 2: vague + entity-unresolved mutation when numeric gap rules did not fire.
     */
    private function shouldFallbackVagueMutationGap(
        FlowCrewContext $context,
        FlowCrewTrace $trace,
        ?float $legacyConf,
        ?float $postConf,
    ): bool {
        if ($postConf === null || $postConf <= 0.0) {
            return false;
        }

        $legacy = $context->legacyIntent;
        $intentName = (string) ($legacy['intent'] ?? '');
        $needsEntity = in_array($intentName, ['UPDATE_STATUS', 'PAYMENT_UPDATE', 'FLOW_DOMAIN_ACTION'], true);
        if (! $needsEntity) {
            return false;
        }

        $eid = (int) ($legacy['entity_id'] ?? 0);
        $post = $trace->normalizedPostIona;
        $entities = is_array($post) && isset($post['entities']) && is_array($post['entities']) ? $post['entities'] : [];
        $hasJob = isset($entities['job_id']) && trim((string) $entities['job_id']) !== '';
        if ($eid > 0 || $hasJob) {
            return false;
        }

        if (! $this->hasVagueCue($context, $trace)) {
            return false;
        }

        // Mirror primary gap: if asymmetric rule would already apply, fallback is redundant.
        $legacyEffective = $legacyConf ?? 0.0;
        $legacyIsLowOrUnknown = $legacyConf === null || $legacyConf <= self::LEGACY_LOW_MAX;
        if ($legacyIsLowOrUnknown && abs($postConf - $legacyEffective) >= self::GAP_ASYMMETRIC_MIN) {
            return false;
        }
        if ($legacyConf !== null && abs($legacyConf - $postConf) >= self::GAP_SYMMETRIC_SUSPICIOUS) {
            return false;
        }

        return true;
    }

    private function hasVagueCue(FlowCrewContext $context, FlowCrewTrace $trace): bool
    {
        $rawLower = mb_strtolower($context->rawMessage);
        if ($this->rawMessageLooksVague($rawLower)) {
            return true;
        }

        $b = $trace->flowAegisBuffer;
        if ($b === null) {
            return false;
        }

        foreach ($b->signals as $s) {
            if (in_array($s->type, ['vague_reference', 'ambiguous_entity'], true)) {
                return true;
            }
        }

        return false;
    }

    private function rawMessageLooksVague(string $rawLower): bool
    {
        if (preg_match('/\b(something|anything|whatever|somehow|kinda|kind of|sort of|maybe|not sure|thing)\b/', $rawLower) === 1) {
            return true;
        }
        if (preg_match('/\b(do|does|did)\s+\w+\s+about\b/', $rawLower) === 1) {
            return true;
        }

        return false;
    }
}
