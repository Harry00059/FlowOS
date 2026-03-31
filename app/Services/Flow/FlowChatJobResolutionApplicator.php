<?php

declare(strict_types=1);

namespace App\Services\Flow;

use App\DTOs\Flow\FlowIntentResult;

/**
 * FlowChat-only: anchor mutating intents to a real job_id from user text when flags
 * indicate an unresolved reference (no_anchor / unknown_number). Does not change
 * FlowLogos/FlowConductor parsers; only post-processes the integration pack.
 */
final class FlowChatJobResolutionApplicator
{
    private const ANCHOR_FLAGS = ['no_anchor', 'unknown_number'];

    /** After successful DB-backed resolution, lift intents above suggest tier (< 0.85). */
    private const RESOLVED_MIN_CONFIDENCE = 0.88;

    public function __construct(
        private readonly JobResolverService $jobResolver,
        private readonly CommandNormalizer $commandNormalizer,
    ) {}

    /**
     * @param  array{
     *     flow_intent: FlowIntentResult,
     *     parser_raw: array<string, mixed>,
     *     normalized: array<string, mixed>,
     *     normalized_commands?: list<array<string, mixed>>
     * }  $pack
     * @param  array{thread_id?: int, job_id?: int|null, user_id: int}  $context
     * @return array{
     *     flow_intent: FlowIntentResult,
     *     parser_raw: array<string, mixed>,
     *     normalized: array<string, mixed>,
     *     normalized_commands?: list<array<string, mixed>>,
     *     entity_resolution: array{attempted: bool, resolved: bool, job_id: int|null}
     * }
     */
    public function apply(array $pack, string $message, array &$context): array
    {
        $meta = [
            'attempted' => false,
            'resolved' => false,
            'job_id' => null,
        ];

        if (isset($pack['normalized_commands']) && is_array($pack['normalized_commands']) && count($pack['normalized_commands']) > 1) {
            $pack['entity_resolution'] = $meta;

            return $pack;
        }

        if (! $this->intentPackNeedsJobAnchor($pack)) {
            $pack['entity_resolution'] = $meta;

            return $pack;
        }

        $needsAnchorFlags = $this->packHasUnresolvedAnchorFlags($pack);
        $jobId = $this->resolvedJobIdFromPack($pack, $context);
        $resolverCalled = false;

        if ($jobId === null && $needsAnchorFlags) {
            $meta['attempted'] = true;
            $resolverCalled = true;
            $jobId = $this->jobResolver->resolveFromText($message);
        }

        if ($jobId === null) {
            $pack['entity_resolution'] = $meta;

            return $pack;
        }

        $stripAndRebuild = $needsAnchorFlags
            || $resolverCalled
            || $this->mutatingIntentsNeedEntityInjection($pack['flow_intent'], $jobId);

        if (! $stripAndRebuild) {
            $meta['resolved'] = true;
            $meta['job_id'] = $jobId;
            $context['job_id'] = $jobId;
            $pack['entity_resolution'] = $meta;

            return $pack;
        }

        if ($needsAnchorFlags && ! $resolverCalled) {
            $meta['attempted'] = true;
        }

        $meta['resolved'] = true;
        $meta['job_id'] = $jobId;
        $context['job_id'] = $jobId;

        $flow = $pack['flow_intent'];
        $parserRaw = is_array($pack['parser_raw'] ?? null) ? $pack['parser_raw'] : [];
        $patchedRaw = $this->stripAnchorFlags($parserRaw);
        $patchedIntents = $this->patchMutatingIntentsWithJobId($flow->intents, $jobId);

        $minOverall = $this->minIntentConfidence($patchedIntents);
        $newFlow = new FlowIntentResult(
            $patchedIntents,
            $minOverall,
            $patchedRaw,
            $flow->source,
        );

        $pack['flow_intent'] = $newFlow;
        $pack['parser_raw'] = $patchedRaw;
        $pack['normalized'] = $this->commandNormalizer->normalize(trim($message), $newFlow);
        $pack['entity_resolution'] = $meta;

        return $pack;
    }

    private function mutatingIntentsNeedEntityInjection(FlowIntentResult $flow, int $jobId): bool
    {
        if ($jobId <= 0) {
            return false;
        }
        foreach ($flow->intents as $row) {
            if (! in_array((string) ($row['type'] ?? ''), ['UPDATE_STATUS', 'PAYMENT_UPDATE'], true)) {
                continue;
            }
            $data = isset($row['data']) && is_array($row['data']) ? $row['data'] : [];
            if ((int) ($data['entity_id'] ?? 0) <= 0) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $pack
     */
    private function intentPackNeedsJobAnchor(array $pack): bool
    {
        $flow = $pack['flow_intent'] ?? null;
        if (! $flow instanceof FlowIntentResult || $flow->intents === []) {
            return false;
        }

        foreach ($flow->intents as $row) {
            if (in_array((string) ($row['type'] ?? ''), ['UPDATE_STATUS', 'PAYMENT_UPDATE'], true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $pack
     * @param  array{thread_id?: int, job_id?: int|null, user_id: int}  $context
     */
    private function resolvedJobIdFromPack(array $pack, array $context): ?int
    {
        $fromContext = (int) ($context['job_id'] ?? 0);
        if ($fromContext > 0) {
            return $fromContext;
        }

        $norm = isset($pack['normalized']) && is_array($pack['normalized']) ? $pack['normalized'] : [];
        $entities = isset($norm['entities']) && is_array($norm['entities']) ? $norm['entities'] : [];
        $jid = isset($entities['job_id']) ? (int) $entities['job_id'] : 0;

        return $jid > 0 ? $jid : null;
    }

    /**
     * @param  array<string, mixed>  $pack
     */
    private function packHasUnresolvedAnchorFlags(array $pack): bool
    {
        $flags = $this->collectFlags($pack);

        foreach (self::ANCHOR_FLAGS as $f) {
            if (in_array($f, $flags, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $pack
     * @return list<string>
     */
    private function collectFlags(array $pack): array
    {
        $out = [];
        $parser = isset($pack['parser_raw']) && is_array($pack['parser_raw']) ? $pack['parser_raw'] : [];
        $parserFlags = isset($parser['flags']) && is_array($parser['flags']) ? $parser['flags'] : [];
        foreach ($parserFlags as $f) {
            $out[] = strtolower(trim((string) $f));
        }

        $norm = isset($pack['normalized']) && is_array($pack['normalized']) ? $pack['normalized'] : [];
        $normFlags = isset($norm['flags']) && is_array($norm['flags']) ? $norm['flags'] : [];
        foreach ($normFlags as $f) {
            $out[] = strtolower(trim((string) $f));
        }

        return array_values(array_unique($out));
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return array<string, mixed>
     */
    private function stripAnchorFlags(array $raw): array
    {
        $flags = isset($raw['flags']) && is_array($raw['flags']) ? array_values(array_map('strval', $raw['flags'])) : [];
        $filtered = array_values(array_filter(
            $flags,
            static fn (string $f): bool => ! in_array(strtolower($f), self::ANCHOR_FLAGS, true)
        ));
        $raw['flags'] = $filtered;

        return $raw;
    }

    /**
     * @param  list<array{type: string, data?: array<string, mixed>, confidence?: float}>  $intents
     * @return list<array{type: string, data: array<string, mixed>, confidence: float}>
     */
    private function patchMutatingIntentsWithJobId(array $intents, int $jobId): array
    {
        $out = [];
        foreach ($intents as $intent) {
            $type = (string) ($intent['type'] ?? '');
            $data = isset($intent['data']) && is_array($intent['data']) ? $intent['data'] : [];
            $c = (float) ($intent['confidence'] ?? 0.0);

            if (in_array($type, ['UPDATE_STATUS', 'PAYMENT_UPDATE'], true)) {
                if ((int) ($data['entity_id'] ?? 0) <= 0) {
                    $data['entity_id'] = $jobId;
                }
                $c = max($c, self::RESOLVED_MIN_CONFIDENCE);
            }

            $out[] = [
                'type' => $type,
                'data' => $data,
                'confidence' => max(0.0, min(1.0, $c)),
            ];
        }

        return $out;
    }

    /**
     * @param  list<array{type: string, data: array<string, mixed>, confidence: float}>  $intents
     */
    private function minIntentConfidence(array $intents): float
    {
        if ($intents === []) {
            return 0.0;
        }
        $min = 1.0;
        foreach ($intents as $intent) {
            $min = min($min, (float) ($intent['confidence'] ?? 0.0));
        }

        return $min;
    }
}
