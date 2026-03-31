<?php

declare(strict_types=1);

namespace App\Services\Kairon;

use App\Models\Employee;
use App\Services\Flow\AeronService;
use App\Services\Flow\FlowConductorIonBridge;
use App\Services\Language\FuzzyNormalizer;
use App\Services\Language\LearningService;
use App\Services\Kairon\Commands\ConversationExecuteCommand;
use Illuminate\Http\Request;

/**
 * Enforces: FlowConductor → IONA (via bridge) → Kairon → sealed AeronService routing.
 */
final class FlowChatExecutionPipeline
{
    private const KAIRON_REASON_BLOCK_INVALID_COMMAND = 'BLOCK_INVALID_COMMAND';

    public function __construct(
        private readonly FlowConductorIonBridge $conductorIonBridge,
        private readonly KaironGate $kaironGate,
        private readonly AeronService $aeronService,
        private readonly KaironExecutionSeal $seal,
        private readonly LearningService $learningService,
    ) {}

    /**
     * Gate-only preflight (bridge + Kairon) with no Aeron execution / seal.
     *
     * @param  array<string, mixed>  $pack
     * @param  array{intent:string,entity:string,entity_id:int|null,payload:array<string,mixed>,confidence:float}  $legacyIntent
     */
    public function preflightDecision(Employee $user, array $legacyIntent, Request $request, array &$pack, string $rawMessage): KaironDecision
    {
        $intentName = (string) ($legacyIntent['intent'] ?? '');

        if (in_array($intentName, ['GET_ORDERS', 'GET_PENDING'], true)) {
            return KaironDecision::approved('read_only_skip_kairon_preflight');
        }

        $bridgeInput = $this->buildBridgeInput($pack, $legacyIntent, $rawMessage);
        $bridgeResult = $this->conductorIonBridge->handle($bridgeInput);

        $ctx = KaironCommandContext::chat(
            (int) $user->id,
            (string) ($user->role ?? 'employee'),
            traceId: (string) ($bridgeResult['flow_trace_id'] ?? ''),
        );

        $cmd = new ConversationExecuteCommand($bridgeResult, $legacyIntent, $rawMessage, $ctx);

        $decision = $this->kaironGate->decide($cmd, $ctx);
        if (! $decision->isApproved()) {
            $this->maybeLogLearningAfterInvalidBlock($decision, $pack, $rawMessage);
        }

        return $decision;
    }

    /**
     * @param  array<string, mixed>  $pack  Output of FlowIntentService::processWithNormalizedContract
     * @param  array{intent:string,entity:string,entity_id:int|null,payload:array<string,mixed>,confidence:float}  $legacyIntent
     * @return array{type: string, text: string, data: array<string, mixed>, actions: array<int, array<string,mixed>>}
     */
    /**
     * Learning for FlowChat early blocks (no parser/Kairon semantics) — safe append-only.
     *
     * @param  array<string, mixed>  $pack
     */
    public function recordLearningForFlowchatBlockedPack(array &$pack, string $rawMessage): void
    {
        $fc = $pack['flowchat_control'] ?? null;
        if (! is_array($fc) || ($fc['blocked'] ?? false) !== true) {
            return;
        }
        $reason = (string) ($fc['reason'] ?? '');
        $allowedReasons = [
            'flowchat_fallback_tier',
            'flowchat_suggest_tier',
            'flowchat_suggest_suppressed',
            'flowchat_fallback_no_legacy_intent',
            'flowchat_entity_resolver_pending',
        ];
        if (! in_array($reason, $allowedReasons, true)) {
            return;
        }
        if (! isset($pack['normalized']) || ! is_array($pack['normalized'])) {
            $pack['normalized'] = [];
        }
        $norm = $pack['normalized'];
        if ($reason !== 'flowchat_entity_resolver_pending'
            && $this->normalizedPackHasUnderstandingSignal($norm)) {
            return;
        }

        $tokens = FuzzyNormalizer::normalizeSentence($rawMessage);
        $this->logLearningStructured($rawMessage, $tokens, $norm);
        $pack['normalized']['learning_logged'] = true;
    }

    /**
     * @param  array<string, mixed>  $norm
     */
    private function normalizedPackHasUnderstandingSignal(array $norm): bool
    {
        $conf = isset($norm['confidence']) && is_numeric($norm['confidence']) ? (float) $norm['confidence'] : null;
        if ($conf !== null && $conf < 0.5) {
            return false;
        }

        $ns = $norm['normalized_status'] ?? null;
        if (is_string($ns) && trim($ns) !== '') {
            return true;
        }
        $na = $norm['normalized_action'] ?? null;
        if (is_string($na) && trim($na) !== '') {
            return true;
        }
        $st = $norm['status'] ?? null;
        if (is_string($st) && trim($st) !== '') {
            return true;
        }

        return false;
    }

    public function run(Employee $user, array $legacyIntent, Request $request, array &$pack, string $rawMessage): array
    {
        $intentName = (string) ($legacyIntent['intent'] ?? '');

        if (in_array($intentName, ['GET_ORDERS', 'GET_PENDING'], true)) {
            return $this->aeronService->route($legacyIntent, [
                'user' => $user,
                'request' => $request,
            ]);
        }

        $bridgeInput = $this->buildBridgeInput($pack, $legacyIntent, $rawMessage);
        $bridgeResult = $this->conductorIonBridge->handle($bridgeInput);

        $ctx = KaironCommandContext::chat(
            (int) $user->id,
            (string) ($user->role ?? 'employee'),
            traceId: (string) ($bridgeResult['flow_trace_id'] ?? ''),
        );

        $cmd = new ConversationExecuteCommand($bridgeResult, $legacyIntent, $rawMessage, $ctx);
        $decision = $this->kaironGate->decide($cmd, $ctx);

        if (! $decision->isApproved()) {
            $this->maybeLogLearningAfterInvalidBlock($decision, $pack, $rawMessage);
        }

        if ($decision->isApproved()) {
            return $this->seal->runAuthorized(
                fn (): array => $this->aeronService->route($legacyIntent, [
                    'user' => $user,
                    'request' => $request,
                ])
            );
        }

        if ($decision->status === KaironDecision::STATUS_REQUIRES_CONFIRMATION) {
            return [
                'type' => 'message',
                'text' => $decision->reason !== '' ? $decision->reason : 'Confirmation required.',
                'data' => ['kairon' => $decision->toArray()],
                'actions' => [],
            ];
        }

        return [
            'type' => 'error',
            'text' => $decision->reason !== '' ? $decision->reason : 'Action blocked by Kairon.',
            'data' => ['kairon' => $decision->toArray()],
            'actions' => [],
        ];
    }

    /**
     * @param  array<string, mixed>  $pack
     */
    private function maybeLogLearningAfterInvalidBlock(KaironDecision $decision, array &$pack, string $rawMessage): void
    {
        if ($decision->status !== KaironDecision::STATUS_BLOCKED) {
            return;
        }
        if ($decision->reason !== self::KAIRON_REASON_BLOCK_INVALID_COMMAND) {
            return;
        }

        $tokens = FuzzyNormalizer::normalizeSentence($rawMessage);
        $norm = isset($pack['normalized']) && is_array($pack['normalized']) ? $pack['normalized'] : [];
        $this->logLearningStructured($rawMessage, $tokens, $norm);

        if (isset($pack['normalized']) && is_array($pack['normalized'])) {
            $pack['normalized']['learning_logged'] = true;
        }
        if (isset($pack['normalized_commands']) && is_array($pack['normalized_commands'])) {
            foreach ($pack['normalized_commands'] as &$row) {
                if (is_array($row)) {
                    $row['learning_logged'] = true;
                }
            }
            unset($row);
        }
    }

    /**
     * @param  array<string, mixed>  $pack
     * @param  array<string, mixed>  $legacyIntent
     * @return array<string, mixed>
     */
    private function buildBridgeInput(array $pack, array $legacyIntent, string $rawMessage): array
    {
        $ionaContext = [];

        if (isset($pack['normalized_commands']) && is_array($pack['normalized_commands']) && $pack['normalized_commands'] !== []) {
            $commands = [];
            foreach ($pack['normalized_commands'] as $row) {
                if (is_array($row)) {
                    $commands[] = $this->mergeLegacyJobIntoNormalized($row, $legacyIntent);
                }
            }

            return array_merge(
                ['commands' => $commands, 'raw' => $rawMessage, 'iona_context' => $ionaContext],
                []
            );
        }

        $normalized = isset($pack['normalized']) && is_array($pack['normalized']) ? $pack['normalized'] : [];

        return array_merge(
            $this->mergeLegacyJobIntoNormalized($normalized, $legacyIntent),
            ['raw' => $rawMessage, 'iona_context' => $ionaContext]
        );
    }

    /**
     * @param  array<string, mixed>  $normalized
     * @param  array<string, mixed>  $legacyIntent
     * @return array<string, mixed>
     */
    private function mergeLegacyJobIntoNormalized(array $normalized, array $legacyIntent): array
    {
        $eid = (int) ($legacyIntent['entity_id'] ?? 0);
        if ($eid <= 0) {
            return $normalized;
        }

        $out = $normalized;
        $entities = isset($out['entities']) && is_array($out['entities']) ? $out['entities'] : [];
        if (! isset($entities['job_id']) || trim((string) $entities['job_id']) === '') {
            $entities['job_id'] = (string) $eid;
        }
        $out['entities'] = $entities;

        return $out;
    }

    /**
     * @param  array<string, mixed>  $norm
     * @param  list<string>  $tokens
     */
    private function logLearningStructured(string $rawMessage, array $tokens, array $norm): void
    {
        $fuzzyTokens = isset($norm['fuzzy_tokens']) && is_array($norm['fuzzy_tokens'])
            ? array_values(array_map(static fn ($t): string => (string) $t, $norm['fuzzy_tokens']))
            : null;

        $suggested = isset($norm['normalized_action']) && is_string($norm['normalized_action'])
            ? trim($norm['normalized_action'])
            : null;
        if ($suggested === '') {
            $suggested = null;
        }

        $confidence = isset($norm['confidence']) && is_numeric($norm['confidence'])
            ? (float) $norm['confidence']
            : null;

        $aliasKey = self::inferAliasKeyFromNorm($norm, $tokens);

        $this->learningService->logUnknownPhrase(
            $rawMessage,
            $tokens,
            $fuzzyTokens,
            $suggested,
            $confidence,
            $aliasKey,
        );
    }

    /**
     * @param  array<string, mixed>  $norm
     * @param  list<string>  $tokens
     */
    private static function inferAliasKeyFromNorm(array $norm, array $tokens): ?string
    {
        $unk = $norm['unknown_tokens'] ?? [];
        if (is_array($unk) && $unk !== []) {
            $t = mb_strtolower(trim((string) ($unk[0] ?? '')));
            if ($t !== '' && ! in_array($t, ['job', 'order', 'id'], true)) {
                return $t;
            }
        }

        $skip = array_flip(['job', 'order', 'id', 'for', 'and', 'the', 'a', 'to', 'on']);

        foreach ($tokens as $t) {
            $t = mb_strtolower(trim((string) $t));
            if ($t === '' || is_numeric($t)) {
                continue;
            }
            if (isset($skip[$t])) {
                continue;
            }

            return $t;
        }

        return null;
    }
}
