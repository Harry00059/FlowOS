<?php

declare(strict_types=1);

namespace App\Services\FlowCrew\FlowAegis\Detectors;

use App\Services\FlowCrew\FlowAegis\FlowAegisSignal;
use App\Services\FlowCrew\FlowCrewContext;
use App\Services\FlowCrew\FlowCrewTrace;

final class AmbiguityPostIonaFlowAegisDetector implements FlowAegisDetectorInterface
{
    public function analyze(FlowCrewContext $context, FlowCrewTrace $trace): ?FlowAegisSignal
    {
        $post = $trace->normalizedPostIona;
        if ($post === null || $post === []) {
            return null;
        }

        $legacy = $context->legacyIntent;
        $rawLower = mb_strtolower($context->rawMessage);
        $intentName = (string) ($legacy['intent'] ?? '');
        $needsEntity = in_array($intentName, ['UPDATE_STATUS', 'PAYMENT_UPDATE', 'FLOW_DOMAIN_ACTION'], true);
        $eid = (int) ($legacy['entity_id'] ?? 0);

        $entities = isset($post['entities']) && is_array($post['entities']) ? $post['entities'] : [];
        $hasJob = isset($entities['job_id']) && trim((string) $entities['job_id']) !== '';

        if ($needsEntity && ! $hasJob && $eid <= 0) {
            return new FlowAegisSignal(
                'missing_entity_post_iona',
                FlowAegisSignal::SEVERITY_HIGH,
                0.7,
                'IONA normalized payload lacks resolvable entity for a mutating intent.',
                'post_iona',
            );
        }

        if ($needsEntity && preg_match('/\b(order|job)\b/', $rawLower) !== 1
            && preg_match('/\#\d+/', $rawLower) !== 1 && ! $hasJob && $eid <= 0) {
            return new FlowAegisSignal(
                'ambiguous_entity',
                FlowAegisSignal::SEVERITY_MEDIUM,
                0.5,
                'Message lacks explicit job/order anchor after IONA.',
                'post_iona',
            );
        }

        return null;
    }
}
