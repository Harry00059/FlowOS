<?php

declare(strict_types=1);

namespace App\Services\FlowCrew\FlowAegis\Detectors;

use App\Services\FlowCrew\FlowAegis\FlowAegisSignal;
use App\Services\FlowCrew\FlowCrewContext;
use App\Services\FlowCrew\FlowCrewTrace;

final class AmbiguityPreIntentFlowAegisDetector implements FlowAegisDetectorInterface
{
    public function analyze(FlowCrewContext $context, FlowCrewTrace $trace): ?FlowAegisSignal
    {
        $legacy = $context->legacyIntent;
        $pack = $context->pack;
        $rawLower = mb_strtolower($context->rawMessage);
        $intentName = (string) ($legacy['intent'] ?? '');
        $needsEntity = in_array($intentName, ['UPDATE_STATUS', 'PAYMENT_UPDATE', 'FLOW_DOMAIN_ACTION'], true);
        $eid = (int) ($legacy['entity_id'] ?? 0);

        if ($this->isContradiction($rawLower)) {
            return new FlowAegisSignal(
                'contradiction',
                FlowAegisSignal::SEVERITY_HIGH,
                0.85,
                'User message contains conflicting or cancelled intent cues.',
                'pre_intent',
            );
        }

        if ($needsEntity && $eid <= 0 && preg_match('/\b(that|those|this|it)\b/', $rawLower) === 1) {
            return new FlowAegisSignal(
                'vague_reference',
                FlowAegisSignal::SEVERITY_HIGH,
                0.75,
                'Mutation intent references vague deictic without resolved entity id.',
                'pre_intent',
            );
        }

        $fc = $pack['flowchat_control'] ?? null;
        if (is_array($fc) && ($fc['blocked'] ?? false) === true
            && (string) ($fc['reason'] ?? '') === 'flowchat_entity_resolver_pending') {
            return new FlowAegisSignal(
                'entity_resolver_pending',
                FlowAegisSignal::SEVERITY_HIGH,
                0.8,
                'FlowChat entity resolution is still pending.',
                'pre_intent',
            );
        }

        if ($needsEntity && $eid <= 0 && preg_match('/\b(that|those|this|it)\b/', $rawLower) !== 1) {
            return new FlowAegisSignal(
                'ambiguous_entity',
                FlowAegisSignal::SEVERITY_MEDIUM,
                0.55,
                'Mutation intent lacks entity_id before IONA normalization.',
                'pre_intent',
            );
        }

        return null;
    }

    private function isContradiction(string $raw): bool
    {
        if (preg_match('/\b(never mind|nevermind)\b/', $raw) === 1) {
            return true;
        }
        if (preg_match('/\b(wait|actually|hang on)\b.*\b(don\'t|dont|do not|no|leave it|cancel|stop)\b/', $raw) === 1) {
            return true;
        }

        return preg_match('/\b(yes|yeah|yep)\b.*\b(but no|never mind|cancel that)\b/', $raw) === 1;
    }
}
