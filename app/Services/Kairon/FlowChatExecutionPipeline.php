<?php

declare(strict_types=1);

namespace App\Services\Kairon;

use App\Models\Employee;
use App\Services\Flow\AeronService;
use App\Services\Flow\ExecutionSealAssertion;
use App\Services\Flow\FlowConductorIonBridge;
use App\Services\FlowCrew\FlowAegis;
use App\Services\FlowCrew\FlowCrewTrace;
use App\Services\FlowCrew\UnauthorizedExecutionPathException;
use App\Services\Kairon\Commands\ConversationExecuteCommand;
use App\Services\Language\FuzzyNormalizer;
use App\Services\Language\LearningService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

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
        private readonly FlowAegis $flowAegis,
        private readonly ConfirmationTokenService $confirmationTokens,
    ) {}

    /**
     * Gate-only preflight (bridge + Kairon) with no Aeron execution / seal.
     *
     * @param  array<string, mixed>  $pack
     * @param  array{intent:string,entity:string,entity_id:int|null,payload:array<string,mixed>,confidence:float}  $legacyIntent
     */
    public function preflightDecision(Employee $user, array $legacyIntent, Request $request, array &$pack, string $rawMessage, ?FlowCrewTrace $crewTrace = null): KaironDecision
    {
        if ($crewTrace !== null) {
            $crewTrace->captureInput((int) $user->id, $rawMessage, $legacyIntent, $pack);
        }

        $intentName = (string) ($legacyIntent['intent'] ?? '');

        if (in_array($intentName, ['GET_ORDERS', 'GET_PENDING', 'GET_INVOICES'], true)) {
            $decision = KaironDecision::approved('read_only_skip_kairon_preflight');
            if ($crewTrace !== null) {
                $crewTrace->recordKairon($decision);
                $this->applyTraceDecision($crewTrace, $decision);
            }

            return $decision;
        }

        $bridgeInput = $this->buildBridgeInput($pack, $legacyIntent, $rawMessage);
        $bridgeResult = $this->conductorIonBridge->handle($bridgeInput);
        $this->applyIntentAuthorityLock($bridgeResult, $legacyIntent, $crewTrace);

        if ($crewTrace !== null) {
            $crewTrace->setFlowTraceId((string) ($bridgeResult['flow_trace_id'] ?? ''));
            $crewTrace->recordConductorIona($bridgeResult);
            $this->flowAegis->postIona($crewTrace, $pack, $rawMessage, $legacyIntent);
            $this->flowAegis->preExecutionGuard($crewTrace, $pack, $legacyIntent);
        }

        $ctx = KaironCommandContext::chat(
            (int) $user->id,
            (string) ($user->role ?? 'employee'),
            traceId: (string) ($bridgeResult['flow_trace_id'] ?? ''),
        );

        $cmd = new ConversationExecuteCommand($bridgeResult, $legacyIntent, $rawMessage, $ctx);

        $gateDecision = $this->kaironGate->decide($cmd, $ctx);
        $decision = $gateDecision;
        if ($crewTrace !== null) {
            $crewTrace->recordKairon($gateDecision);
            $decision = $this->flowAegis->applyKaironOversight($crewTrace, $gateDecision, $pack, $rawMessage, $legacyIntent);
            if ($decision->status !== $gateDecision->status || $decision->reason !== $gateDecision->reason) {
                $crewTrace->recordAegisOverride($gateDecision, $decision, 'flow_aegis_oversight');
            }
            $this->applyTraceDecision($crewTrace, $decision);
        }
        if (! $decision->isApproved()) {
            $this->maybeLogLearningAfterInvalidBlock($decision, $pack, $rawMessage);
        }

        return $decision;
    }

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

    /**
     * @param  array<string, mixed>  $pack  Output of FlowIntentService::processWithNormalizedContract
     * @param  array{intent:string,entity:string,entity_id:int|null,payload:array<string,mixed>,confidence:float}  $legacyIntent
     * @return array{type: string, text: string, data: array<string, mixed>, actions: array<int, array<string,mixed>>}
     */
    public function run(Employee $user, array $legacyIntent, Request $request, array &$pack, string $rawMessage, ?FlowCrewTrace $crewTrace = null): array
    {
        if ($crewTrace !== null) {
            $crewTrace->captureInput((int) $user->id, $rawMessage, $legacyIntent, $pack);
        }

        $intentName = (string) ($legacyIntent['intent'] ?? '');

        if (in_array($intentName, ['GET_ORDERS', 'GET_PENDING', 'GET_INVOICES'], true)) {
            if ($crewTrace !== null) {
                $crewTrace->recordReadOnlyShortCircuit('run', $intentName);
                $crewTrace->traceDecision = 'approved';
            }

            $guard = $this->flowAegis->preReadGuard($user, $legacyIntent, $request);
            if (! ($guard['allowed'] ?? false)) {
                if (! (bool) config('flowcrew.strict_mode', true)) {
                    Log::warning('flowcrew.pre_read_guard_non_strict_continue', [
                        'user_id' => $user->id,
                        'intent' => $intentName,
                        'guard' => $guard,
                    ]);
                } else {
                    if ($crewTrace !== null) {
                        $crewTrace->traceDecision = 'blocked';
                        $crewTrace->markSealValid(false);
                    }

                    return [
                        'type' => 'error',
                        'text' => ($guard['reason'] ?? '') !== ''
                            ? (string) $guard['reason']
                            : 'Read operation not permitted.',
                        'data' => [
                            'flow_aegis' => ['pre_read_guard' => $guard],
                        ],
                        'actions' => [],
                    ];
                }
            }

            $out = $this->seal->runAuthorized(function () use (&$legacyIntent, $user, $request, $crewTrace): array {
                $this->seal->stampLegacyIntentForExecution($legacyIntent);
                $sealErr = $this->assertPayloadSealOrErrorResponse($legacyIntent);
                if ($sealErr !== null) {
                    if ($crewTrace !== null) {
                        $crewTrace->markSealValid(false);
                    }

                    return $sealErr;
                }
                if ($crewTrace !== null) {
                    $crewTrace->markExecutionStarted();
                }
                $route = $this->aeronService->route($legacyIntent, [
                    'user' => $user,
                    'request' => $request,
                ]);
                if ($crewTrace !== null) {
                    $crewTrace->markAeronInvoked();
                    $crewTrace->markExecutionCompleted();
                    $crewTrace->markSealValid(true);
                    $this->flowAegis->postExecution($crewTrace, $route, $legacyIntent);
                }

                return $route;
            });

            return $out;
        }

        $bridgeInput = $this->buildBridgeInput($pack, $legacyIntent, $rawMessage);
        $bridgeResult = $this->conductorIonBridge->handle($bridgeInput);
        $this->applyIntentAuthorityLock($bridgeResult, $legacyIntent, $crewTrace);

        if ($crewTrace !== null) {
            $crewTrace->setFlowTraceId((string) ($bridgeResult['flow_trace_id'] ?? ''));
            $crewTrace->recordConductorIona($bridgeResult);
            $this->flowAegis->postIona($crewTrace, $pack, $rawMessage, $legacyIntent);
            $this->flowAegis->preExecutionGuard($crewTrace, $pack, $legacyIntent);
        }

        $ctx = KaironCommandContext::chat(
            (int) $user->id,
            (string) ($user->role ?? 'employee'),
            traceId: (string) ($bridgeResult['flow_trace_id'] ?? ''),
        );

        $cmd = new ConversationExecuteCommand($bridgeResult, $legacyIntent, $rawMessage, $ctx);
        $gateDecision = $this->kaironGate->decide($cmd, $ctx);
        $decision = $gateDecision;

        if ($crewTrace !== null) {
            $crewTrace->recordKairon($gateDecision);
            $decision = $this->flowAegis->applyKaironOversight($crewTrace, $gateDecision, $pack, $rawMessage, $legacyIntent);
            if ($decision->status !== $gateDecision->status || $decision->reason !== $gateDecision->reason) {
                $crewTrace->recordAegisOverride($gateDecision, $decision, 'flow_aegis_oversight');
            }
            $this->applyTraceDecision($crewTrace, $decision);
        }

        if (! $decision->isApproved()) {
            $this->maybeLogLearningAfterInvalidBlock($decision, $pack, $rawMessage);
        }

        if ($decision->isApproved()) {
            return $this->seal->runAuthorized(function () use (&$legacyIntent, $user, $request, $crewTrace, $decision): array {
                $gateErr = $this->assertKaironApprovedBeforeAeron($decision, false);
                if ($gateErr !== null) {
                    if ($crewTrace !== null) {
                        $crewTrace->markSealValid(false);
                    }

                    return $gateErr;
                }

                $this->hydrateLegacyIntentFromPostIona($legacyIntent, $crewTrace);

                $this->seal->stampLegacyIntentForExecution($legacyIntent);
                $sealErr = $this->assertPayloadSealOrErrorResponse($legacyIntent);
                if ($sealErr !== null) {
                    if ($crewTrace !== null) {
                        $crewTrace->markSealValid(false);
                    }

                    return $sealErr;
                }
                if ($crewTrace !== null) {
                    $crewTrace->markExecutionStarted();
                }
                $out = $this->aeronService->route($legacyIntent, [
                    'user' => $user,
                    'request' => $request,
                ]);
                if ($crewTrace !== null) {
                    $crewTrace->markAeronInvoked();
                    $crewTrace->markExecutionCompleted();
                    $crewTrace->markSealValid(true);
                    $this->flowAegis->postExecution($crewTrace, $out, $legacyIntent);
                }

                return $out;
            });
        }

        if ($decision->needsConfirmation()) {
            $tokenSource = (($decision->meta['source'] ?? '') === 'aegis')
                ? 'aegis_requires_confirmation'
                : 'kairon_requires_confirmation';

            $confirmToken = $this->confirmationTokens->generate([
                'intent' => $legacyIntent,
                'user_id' => (int) $user->id,
                'pack' => [
                    'parser_raw' => isset($pack['parser_raw']) && is_array($pack['parser_raw']) ? $pack['parser_raw'] : [],
                    'normalized' => isset($pack['normalized']) && is_array($pack['normalized']) ? $pack['normalized'] : [],
                    'flowchat_control' => isset($pack['flowchat_control']) && is_array($pack['flowchat_control']) ? $pack['flowchat_control'] : [],
                    'entity_resolution' => isset($pack['entity_resolution']) && is_array($pack['entity_resolution']) ? $pack['entity_resolution'] : [],
                ],
                'user_message' => $rawMessage,
                'source' => $tokenSource,
            ]);

            return [
                'type' => 'confirmation',
                'text' => 'Please confirm this action before proceeding.',
                'data' => [
                    'confirmation_required' => true,
                    'reason' => $decision->reason,
                    'kairon' => $decision->toArray(),
                    'confirm_token' => $confirmToken,
                ],
                'actions' => [],
            ];
        }

        $kairon = $decision->toArray();
        if (($kairon['status'] ?? '') === '') {
            $kairon['status'] = KaironDecision::STATUS_BLOCKED;
        }

        return [
            'type' => 'blocked',
            'text' => $decision->reason !== '' ? $decision->reason : 'Action blocked by Kairon.',
            'data' => [
                'kairon' => $kairon,
            ],
            'actions' => [],
        ];
    }

    private function applyTraceDecision(FlowCrewTrace $trace, KaironDecision $decision): void
    {
        $trace->traceDecision = match ($decision->status) {
            KaironDecision::STATUS_APPROVED => 'approved',
            KaironDecision::STATUS_BLOCKED => 'blocked',
            KaironDecision::STATUS_REQUIRES_CONFIRMATION => 'confirm',
            default => $decision->status,
        };
    }

    /**
     * @param  array<string, mixed>  $bridgeResult
     * @param  array{intent:string,entity:string,entity_id:int|null,payload:array<string,mixed>,confidence:float}  $legacyIntent
     */
    private function applyIntentAuthorityLock(array $bridgeResult, array &$legacyIntent, ?FlowCrewTrace $crewTrace): void
    {
        $bridgeIntent = $bridgeResult['intent'] ?? null;
        if (! is_string($bridgeIntent)) {
            return;
        }
        $bridgeIntent = trim($bridgeIntent);
        if ($bridgeIntent === '' || str_contains($bridgeIntent, '+')) {
            return;
        }

        if ($crewTrace !== null) {
            $crewTrace->bridgeIntent = $bridgeIntent;
        }

        $legacyKey = (string) ($legacyIntent['intent'] ?? $legacyIntent['name'] ?? '');
        $norm = static function (string $s): string {
            return strtoupper(str_replace(['-', ' '], '_', trim($s)));
        };

        if ($norm($legacyKey) === $norm($bridgeIntent)) {
            return;
        }

        Log::warning('flowos.intent_mismatch', [
            'trace' => 'intent_authority_lock',
            'legacy_intent' => $legacyKey,
            'bridge_intent' => $bridgeIntent,
        ]);

        if ($crewTrace !== null) {
            $crewTrace->steps[] = [
                'step' => 'intent_mismatch',
                'detail' => [
                    'legacy_intent' => $legacyKey,
                    'bridge_intent' => $bridgeIntent,
                ],
            ];
            $crewTrace->recordFlowAegisTrace('intent_authority_lock', [
                'signal' => 'intent_mismatch',
                'legacy_intent' => $legacyKey,
                'bridge_intent' => $bridgeIntent,
            ]);
        }

        $corrected = $norm($bridgeIntent);
        $legacyIntent['intent'] = $corrected;
        if (array_key_exists('name', $legacyIntent)) {
            $legacyIntent['name'] = $corrected;
        }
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
        $out = $normalized;
        $entities = isset($out['entities']) && is_array($out['entities']) ? $out['entities'] : [];
        $eid = (int) ($legacyIntent['entity_id'] ?? 0);
        if ($eid > 0) {
            if (! isset($entities['job_id']) || trim((string) $entities['job_id']) === '') {
                $entities['job_id'] = (string) $eid;
            }
        }
        $legacyName = strtoupper(trim((string) ($legacyIntent['intent'] ?? '')));
        $payload = isset($legacyIntent['payload']) && is_array($legacyIntent['payload']) ? $legacyIntent['payload'] : [];
        if ($legacyName === 'CREATE_CUSTOMER') {
            foreach (['name', 'phone', 'address'] as $k) {
                $v = $payload[$k] ?? null;
                if ($v !== null && $v !== '') {
                    $entities[$k] = is_string($v) ? $v : $v;
                }
            }
            if (! empty($payload['name']) && empty($entities['customer'])) {
                $entities['customer'] = (string) $payload['name'];
            }
        }
        if ($legacyName === 'CREATE_JOB') {
            foreach (['customer_id', 'customer_name', 'job_type', 'event_date'] as $k) {
                if (! array_key_exists($k, $payload)) {
                    continue;
                }
                $v = $payload[$k];
                if ($v === null || $v === '') {
                    continue;
                }
                $entities[$k] = $k === 'customer_id' ? (int) $v : (string) $v;
            }
        }
        $out['entities'] = $entities;

        return $out;
    }

    /**
     * @param  array{intent:string,entity:string,entity_id:int|null,payload:array<string,mixed>,confidence:float}  $legacyIntent
     */
    private function hydrateLegacyIntentFromPostIona(array &$legacyIntent, ?FlowCrewTrace $crewTrace): void
    {
        if ($crewTrace === null || ! is_array($crewTrace->normalizedPostIona)) {
            return;
        }
        $intent = strtoupper(trim((string) ($legacyIntent['intent'] ?? '')));
        if (! in_array($intent, ['CREATE_CUSTOMER', 'CREATE_JOB'], true)) {
            return;
        }
        $entities = $crewTrace->normalizedPostIona['entities'] ?? null;
        if (! is_array($entities) || $entities === []) {
            return;
        }
        $legacyIntent['payload'] ??= [];
        if (! is_array($legacyIntent['payload'])) {
            $legacyIntent['payload'] = [];
        }
        $keys = $intent === 'CREATE_CUSTOMER'
            ? ['name', 'phone', 'address', 'customer']
            : ['customer_id', 'customer_name', 'job_type', 'event_date'];
        foreach ($keys as $k) {
            if (! array_key_exists($k, $entities)) {
                continue;
            }
            $v = $entities[$k];
            if ($v === null || $v === '') {
                continue;
            }
            $legacyIntent['payload'][$k] = $v;
        }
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

    /**
     * Read-only GET_* paths skip Kairon; pass {@code $readShortCircuit} true so this gate is not applied.
     *
     * @return array{type: string, text: string, data: array<string, mixed>, actions: array<int, array<string, mixed>>}|null
     */
    private function assertKaironApprovedBeforeAeron(?KaironDecision $decision, bool $readShortCircuit): ?array
    {
        if ($readShortCircuit) {
            return null;
        }
        if ($decision !== null && $decision->isApproved()) {
            return null;
        }

        return [
            'type' => 'error',
            'text' => 'Execution blocked: Kairon approval required before Aeron routing.',
            'data' => ['gate' => 'kairon'],
            'actions' => [],
        ];
    }

    /**
     * @param  array{intent:string,entity:string,entity_id:int|null,payload:array<string,mixed>,confidence:float}  $legacyIntent
     * @return array{type: string, text: string, data: array<string, mixed>, actions: array<int, array<string, mixed>>}|null
     */
    private function assertPayloadSealOrErrorResponse(array $legacyIntent): ?array
    {
        try {
            ExecutionSealAssertion::assertPayloadSealApproved($legacyIntent);
        } catch (UnauthorizedExecutionPathException) {
            return [
                'type' => 'error',
                'text' => 'Execution blocked: missing seal',
                'data' => ['seal' => 'missing'],
                'actions' => [],
            ];
        }

        return null;
    }
}
