<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\DTOs\Flow\FlowIntentResult;
use App\Models\Employee;
use App\Services\Flow\FlowChatJobResolutionApplicator;
use App\Services\Flow\FlowIntentService;
use App\Services\Flow\FlowIntentSuggestionCooldown;
use App\Services\Flow\FlowMultiIntentExecutor;
use App\Services\FlowCrew\FlowAegis;
use App\Services\FlowCrew\FlowAegisResult;
use App\Services\FlowCrew\FlowCrewContext;
use App\Services\FlowCrew\FlowCrewOrchestrator;
use App\Services\FlowCrew\FlowCrewResult;
use App\Services\FlowCrew\FlowCrewTrace;
use App\Services\FlowLogos\EntityResolver;
use App\Services\FlowLogos\FlowchatAuditLogger;
use App\Services\FlowLogos\IntentValidator;
use App\Services\Kairon\ConfirmationTokenService;
use App\Services\Kairon\FlowChatExecutionPipeline;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;

final class FlowChatController extends Controller
{
    public function __construct(
        private readonly FlowIntentService $flowIntent,
        private readonly FlowIntentSuggestionCooldown $flowIntentSuggestionCooldown,
        private readonly FlowMultiIntentExecutor $multiIntentExecutor,
        private readonly IntentValidator $validator,
        private readonly EntityResolver $resolver,
        private readonly FlowCrewOrchestrator $flowCrewOrchestrator,
        private readonly FlowChatExecutionPipeline $chatExecutionPipeline,
        private readonly FlowChatJobResolutionApplicator $jobResolutionApplicator,
        private readonly FlowchatAuditLogger $auditLogger,
        private readonly FlowAegis $flowAegis,
        private readonly ConfirmationTokenService $confirmationTokenService,
    ) {}

    public function handle(Request $request): JsonResponse
    {
        $started = microtime(true);

        if (! config('flowchat.enabled', false)) {
            return response()->json($this->response('error', 'FlowChat is disabled.'), 404);
        }

        /** @var Employee|null $user */
        $user = $request->user();
        if (! $user instanceof Employee) {
            return response()->json($this->response('error', 'Unauthorized.'), 403);
        }

        $rateKey = sprintf('flowchat:command:%d', (int) $user->id);
        if (RateLimiter::tooManyAttempts($rateKey, 20)) {
            return response()->json($this->response('error', 'Too many requests. Please wait a moment.'), 429);
        }
        RateLimiter::hit($rateKey, 60);

        $message = trim((string) $request->input('message', ''));
        if ($message === '') {
            $emptyPack = ['normalized' => [], 'parser_raw' => []];
            $resp = $this->response('error', 'Please type a command.');
            $resp = $this->mergeFlowChatEarlyExitAegis($request, $user, $emptyPack, $message, null, $resp, [
                'http_status' => 422,
                'execution_path' => 'no_execution',
                'payload_type' => 'error',
            ]);

            return response()->json($resp, 422);
        }

        $confirmToken = trim((string) $request->input('confirm_token', ''));

        if ($confirmToken !== '') {
            return $this->handleConfirmationTurn($request, $user, $message, $confirmToken, $started);
        }

        return $this->handleInterpretationTurn($request, $user, $message, $started);
    }

    private function handleInterpretationTurn(Request $request, Employee $user, string $message, float $started): JsonResponse
    {
        $context = [
            'thread_id' => 0,
            'job_id' => null,
            'user_id' => (int) $user->id,
        ];

        $pack = $this->flowIntent->processWithNormalizedContract($message, $context);
        $pack = $this->jobResolutionApplicator->apply($pack, $message, $context);
        $this->applyEntityOptionalToPack($pack);
        $flow = $pack['flow_intent'];
        $tier = $flow->tier();

        $pack['requires_confirmation'] = false;
        $passThroughToKairon = $this->shouldPassThroughToKaironPack($pack, $flow);

        if (! $passThroughToKairon && $this->normalizedContractForcesKaironPassThrough($pack)) {
            $passThroughToKairon = true;
            $pack['flowchat_pass_reason'] = 'normalized_override';
        }

        if ($passThroughToKairon) {
            $pack['requires_confirmation'] = $this->shouldAttachSoftConfirmHint($message, $pack, $flow);
        }

        if (! $passThroughToKairon && $tier === 'ignore') {
            $this->stampFlowchatControl($pack, blocked: true, passedToKairon: false, reason: 'flowchat_fallback_tier');
            $this->chatExecutionPipeline->recordLearningForFlowchatBlockedPack($pack, $message);

            $fb = $this->response(
                'fallback',
                'I couldn\'t understand. Open orders page?',
                $this->attachIntegrationPack([
                    'href' => route('employee.jobs.index'),
                ], $pack),
                [['label' => 'Open orders', 'href' => route('employee.jobs.index')]]
            );
            $fb = $this->mergeFlowChatEarlyExitAegis($request, $user, $pack, $message, null, $fb);

            return response()->json($fb, 200);
        }

        if (! $passThroughToKairon && $tier === 'suggest') {
            if ($this->flowIntentSuggestionCooldown->shouldSuppress(0, $flow->intents)) {
                $this->stampFlowchatControl($pack, blocked: true, passedToKairon: false, reason: 'flowchat_suggest_suppressed');
                $this->chatExecutionPipeline->recordLearningForFlowchatBlockedPack($pack, $message);

                $sup = $this->response(
                    'message',
                    'Suggestions were recently shown; try again in a moment.',
                    $this->attachIntegrationPack([
                        'suggestions' => [],
                        'structured_suggestions' => [],
                        'overall_confidence' => $flow->overallConfidence,
                        'suggestions_suppressed' => true,
                    ], $pack),
                    []
                );
                $sup = $this->mergeFlowChatEarlyExitAegis($request, $user, $pack, $message, null, $sup);

                return response()->json($sup, 200);
            }
            $this->flowIntentSuggestionCooldown->recordShown(0, $flow->intents);
            $this->stampFlowchatControl($pack, blocked: true, passedToKairon: false, reason: 'flowchat_suggest_tier');
            $this->chatExecutionPipeline->recordLearningForFlowchatBlockedPack($pack, $message);

            $sug = $this->response(
                'message',
                'Did you mean one of these?',
                $this->attachIntegrationPack([
                    'suggestions' => $flow->suggestions(),
                    'structured_suggestions' => $flow->structuredSuggestions(),
                    'overall_confidence' => $flow->overallConfidence,
                ], $pack),
                []
            );
            $sug = $this->mergeFlowChatEarlyExitAegis($request, $user, $pack, $message, null, $sug);

            return response()->json($sug, 200);
        }

        $mutating = $this->flowIntent->enrichIntentsWithContext($flow->mutatingIntents(), $context);
        $singleMutatingPassThrough = $passThroughToKairon && count($mutating) === 1;

        if (count($mutating) > 1) {
            $this->stampFlowchatControl($pack, blocked: true, passedToKairon: false, reason: 'flowchat_confirmation_required_before_execution');

            try {
                $bundle = $this->flowIntent->normalizeBundle($mutating, $context);
                $encoded = json_encode($bundle, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            } catch (\JsonException) {
                $this->stampFlowchatControl($pack, blocked: true, passedToKairon: false, reason: 'flowchat_confirmation_bundle_error');
                $err = $this->attachIntegrationPackToResult(
                    $this->response('error', 'Could not build confirmation.'),
                    $pack
                );
                $err = $this->mergeFlowChatEarlyExitAegis($request, $user, $pack, $message, null, $err, [
                    'http_status' => 422,
                    'execution_path' => 'no_execution',
                    'payload_type' => 'error',
                ]);

                return response()->json($err, 422);
            }
            $hash = hash('sha256', $encoded);
            $token = bin2hex(random_bytes(16));
            Cache::put($this->confirmKey($user->id, $token), [
                'user_id' => (int) $user->id,
                'bundle' => $bundle,
                'payload_hash' => $hash,
                'context' => $context,
                'message_id' => 0,
                'parser_raw' => $pack['parser_raw'],
                'normalized' => $pack['normalized'],
                'entity_resolution' => $pack['entity_resolution'] ?? [
                    'attempted' => false,
                    'resolved' => false,
                    'job_id' => null,
                ],
                'flowchat_control' => $pack['flowchat_control'] ?? [
                    'blocked' => true,
                    'passed_to_kairon' => false,
                    'reason' => 'flowchat_confirmation_required_before_execution',
                ],
                'requires_confirmation' => $pack['requires_confirmation'] ?? false,
                'user_message' => $message,
            ], now()->addSeconds(600));

            $summaryParts = $flow->suggestions();
            $summary = $summaryParts !== [] ? implode(' ', $summaryParts) : 'Confirm these actions?';

            $resp = $this->response(
                'confirmation',
                $summary,
                $this->attachIntegrationPack([
                    'intents_preview' => array_map(static fn (array $i): string => (string) ($i['type'] ?? ''), $mutating),
                    'confirm_token' => $token,
                ], $pack),
                [
                    [
                        'label' => 'Confirm all',
                        'confirm_token' => $token,
                    ],
                ],
                $token
            );
            $confirmLegacy = $this->flowIntent->intentRowToLegacy($mutating[0], $context);
            $confirmLegacy = is_array($confirmLegacy) ? $confirmLegacy : null;
            $resp = $this->mergeFlowChatEarlyExitAegis($request, $user, $pack, $message, $confirmLegacy, $resp);
            $this->writeLog($user->id, $message, ['flow_bundle' => $bundle, 'tier' => 'confirm'], $resp, true, $started);

            return response()->json($resp);
        }

        if ($singleMutatingPassThrough && $mutating !== []) {
            $intent = $this->flowIntent->intentRowToLegacy($mutating[0], $context);
        } else {
            $intent = $this->flowIntent->firstIntentToLegacy($flow, $context);
        }
        if ($intent === null && $singleMutatingPassThrough && $mutating !== []) {
            $intent = $this->flowIntent->firstIntentToLegacy($flow, $context);
        }

        if ($intent === null && $passThroughToKairon) {
            $normForAction = $pack['normalized'] ?? null;
            if (is_array($normForAction) && $this->normalizedActionNonEmpty($normForAction)) {
                $intent = $this->syntheticDomainActionLegacy($pack, $context);
            } elseif (is_array($normForAction) && $this->normalizedContractSupportsSyntheticFlowDomain($normForAction)) {
                $intent = $this->syntheticDomainActionLegacyFromContract($pack, $context);
            }
        }

        if ($intent === null) {
            $this->stampFlowchatControl($pack, blocked: true, passedToKairon: false, reason: 'flowchat_fallback_no_legacy_intent');
            $this->chatExecutionPipeline->recordLearningForFlowchatBlockedPack($pack, $message);

            $nf = $this->response(
                'fallback',
                'I couldn\'t understand. Open orders page?',
                $this->attachIntegrationPack([
                    'href' => route('employee.jobs.index'),
                ], $pack),
                [['label' => 'Open orders', 'href' => route('employee.jobs.index')]]
            );
            $nf = $this->mergeFlowChatEarlyExitAegis($request, $user, $pack, $message, null, $nf);

            return response()->json($nf, 200);
        }

        $request->attributes->set('_flowchat_original_message', $message);
        $resolved = $this->resolver->resolve($user, $intent, $request);
        if (! ($resolved['resolved'] ?? false)) {
            $pendingReason = isset($resolved['blocked']) && is_array($resolved['blocked'])
                ? 'flowchat_invalid_job_reference'
                : 'flowchat_entity_resolver_pending';
            $this->stampFlowchatControl($pack, blocked: true, passedToKairon: false, reason: $pendingReason);
            $this->chatExecutionPipeline->recordLearningForFlowchatBlockedPack($pack, $message);
            if (isset($resolved['blocked']) && is_array($resolved['blocked'])) {
                $body = $resolved['blocked'];
            } else {
                $body = $resolved['selection'] ?? $this->response('fallback', 'Please pick an order.');
            }
            $body = $this->mergePackObservabilityIntoResponse($body, $pack);
            $body = $this->mergeFlowChatEarlyExitAegis($request, $user, $pack, $message, $intent, $body);

            return response()->json($body);
        }
        $intent = (array) ($resolved['intent'] ?? $intent);

        $check = $this->validator->validate($user, $intent);
        if (! ($check['ok'] ?? false)) {
            $this->stampFlowchatControl($pack, blocked: true, passedToKairon: false, reason: 'flowchat_intent_validator_rejected');
            $resp = $this->response('error', (string) ($check['error'] ?? 'Command rejected.'));
            $resp = $this->attachIntegrationPackToResult($resp, $pack);
            $resp = $this->mergeFlowChatEarlyExitAegis($request, $user, $pack, $message, $intent, $resp, [
                'http_status' => 422,
                'execution_path' => 'no_execution',
                'payload_type' => 'error',
            ]);
            $this->writeLog($user->id, $message, $intent, $resp, false, $started);

            return response()->json($resp, 422);
        }

        if (
            (bool) config('flowcrew.pitch_mutations_before_execution', true)
            && $singleMutatingPassThrough
            && $mutating !== []
        ) {
            $this->stampFlowchatControl($pack, blocked: true, passedToKairon: false, reason: 'flowchat_pitch_mutation_awaiting_confirmation');

            $token = bin2hex(random_bytes(16));
            Cache::put($this->confirmKey($user->id, $token), [
                'user_id' => (int) $user->id,
                'intent' => $intent,
                'payload_hash' => $this->legacyPayloadHash($intent),
                'parser_raw' => $pack['parser_raw'],
                'normalized' => $pack['normalized'],
                'requires_confirmation' => $pack['requires_confirmation'] ?? false,
                'user_message' => $message,
                'entity_resolution' => $pack['entity_resolution'] ?? [],
                'flowchat_control' => $pack['flowchat_control'] ?? [
                    'blocked' => true,
                    'passed_to_kairon' => false,
                    'reason' => 'flowchat_pitch_mutation_awaiting_confirmation',
                ],
            ], now()->addSeconds(600));

            $summary = $this->pitchSummaryForIntent($intent, $flow);
            $resp = $this->response(
                'confirmation',
                $summary,
                $this->attachIntegrationPack([
                    'intent_preview' => (string) ($intent['intent'] ?? ''),
                    'confirm_token' => $token,
                ], $pack),
                [
                    [
                        'label' => 'Confirm',
                        'confirm_token' => $token,
                    ],
                ],
                $token
            );
            $resp = $this->mergeFlowChatEarlyExitAegis($request, $user, $pack, $message, $intent, $resp);
            $this->writeLog($user->id, $message, $intent, $resp, true, $started);

            return response()->json($resp);
        }

        $passReason = (isset($pack['flowchat_pass_reason']) && is_string($pack['flowchat_pass_reason']) && trim($pack['flowchat_pass_reason']) !== '')
            ? trim((string) $pack['flowchat_pass_reason'])
            : 'pass_through_to_kairon';
        $this->stampFlowchatControl($pack, blocked: false, passedToKairon: true, reason: $passReason);

        $crewResult = $this->flowCrewOrchestrator->handle($user, $intent, $request, $pack, $message);
        $result = $crewResult->response;
        $result = $this->attachIntegrationPackToResult($result, $pack);
        $result = $this->flowAegis->applyLastMileIntervention($crewResult->trace, $result, $intent);
        $effectiveAegis = $crewResult->trace->flowAegisResult ?? $crewResult->flowAegis;
        $result = $this->attachFlowAegisToResponseData($result, $crewResult->trace, $effectiveAegis);
        $result = $this->maybeAttachFlowAegisSmoke($result, new FlowCrewResult($result, $crewResult->trace, $crewResult->context, $effectiveAegis));
        $this->writeLog($user->id, $message, $intent, $result, $result['type'] !== 'error', $started);

        return response()->json($result);
    }

    private function handleConfirmationTurn(Request $request, Employee $user, string $message, string $confirmToken, float $started): JsonResponse
    {
        $kaironResume = $this->confirmationTokenService->validate($confirmToken);
        if (is_array($kaironResume)) {
            $tokenUid = (int) ($kaironResume['user_id'] ?? 0);
            if ($tokenUid !== (int) $user->id) {
                return response()->json($this->response('error', 'Confirmation token is invalid.'), 422);
            }
            $intent = $kaironResume['intent'] ?? null;
            if (! is_array($intent) || $intent === []) {
                return response()->json($this->response('error', 'Confirmation expired. Please run the command again.'), 422);
            }
            if (! isset($intent['payload']) || ! is_array($intent['payload'])) {
                $intent['payload'] = [];
            }
            $intent['payload']['_flowcrew_confirmation_replay'] = [
                'via' => 'confirm_token',
                'consumed_at' => now()->toIso8601String(),
            ];
            $flowPack = $kaironResume['pack'] ?? [];
            $legacyPack = [
                'parser_raw' => isset($flowPack['parser_raw']) && is_array($flowPack['parser_raw']) ? $flowPack['parser_raw'] : [],
                'normalized' => isset($flowPack['normalized']) && is_array($flowPack['normalized']) ? $flowPack['normalized'] : [],
            ];
            if (isset($flowPack['flowchat_control']) && is_array($flowPack['flowchat_control'])) {
                $legacyPack['flowchat_control'] = $flowPack['flowchat_control'];
            }
            if (isset($flowPack['entity_resolution']) && is_array($flowPack['entity_resolution'])) {
                $legacyPack['entity_resolution'] = $flowPack['entity_resolution'];
            }
            $crewResult = $this->flowCrewOrchestrator->handle(
                $user,
                $intent,
                $request,
                $legacyPack,
                (string) ($kaironResume['user_message'] ?? ''),
            );
            $result = $crewResult->response;
            $result = $this->attachIntegrationPackToResult($result, $legacyPack);
            $result = $this->flowAegis->applyLastMileIntervention($crewResult->trace, $result, $intent);
            $effectiveAegis = $crewResult->trace->flowAegisResult ?? $crewResult->flowAegis;
            $result = $this->attachFlowAegisToResponseData($result, $crewResult->trace, $effectiveAegis);
            $result = $this->maybeAttachFlowAegisSmoke($result, new FlowCrewResult($result, $crewResult->trace, $crewResult->context, $effectiveAegis));
            $this->writeLog($user->id, $message, $intent, $result, $result['type'] !== 'error', $started);

            return response()->json($result);
        }

        $cached = (array) Cache::pull($this->confirmKey($user->id, $confirmToken), []);
        $tokenUserId = (int) ($cached['user_id'] ?? 0);

        if (isset($cached['bundle'], $cached['payload_hash']) && is_array($cached['bundle'])) {
            if ($tokenUserId !== (int) $user->id) {
                return response()->json($this->response('error', 'Confirmation token is invalid.'), 422);
            }
            try {
                $encoded = json_encode($cached['bundle'], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            } catch (\JsonException) {
                return response()->json($this->response('error', 'Confirmation token is invalid.'), 422);
            }
            if (! hash_equals((string) $cached['payload_hash'], hash('sha256', $encoded))) {
                return response()->json($this->response('error', 'Confirmation token is invalid.'), 422);
            }
            $intents = $cached['bundle']['intents'] ?? [];
            if (! is_array($intents) || $intents === []) {
                return response()->json($this->response('error', 'Confirmation expired. Please run the command again.'), 422);
            }
            $ctx = isset($cached['context']) && is_array($cached['context']) ? $cached['context'] : [];
            $ctx['user_id'] = (int) $user->id;
            $ctx['message_id'] = (int) ($cached['message_id'] ?? 0);

            $actionHash = sha1((string) $user->id.'|'.$encoded);
            $actionKey = sprintf('flowchat_action_%d_%s', (int) $user->id, $actionHash);
            if (Cache::has($actionKey)) {
                return response()->json($this->response('message', 'This action is already being processed.'));
            }
            Cache::put($actionKey, true, now()->addSeconds(8));

            $flowPack = [
                'parser_raw' => isset($cached['parser_raw']) && is_array($cached['parser_raw']) ? $cached['parser_raw'] : [],
                'normalized' => isset($cached['normalized']) && is_array($cached['normalized']) ? $cached['normalized'] : [],
            ];
            $result = $this->multiIntentExecutor->executeIntents(
                $user,
                $intents,
                $ctx,
                $request,
                (string) ($cached['user_message'] ?? ''),
                $flowPack
            );
            $result = $this->attachIntegrationPackToResultFromCache($result, $cached);
            $this->writeLog($user->id, $message, ['flow_bundle_confirmed' => $intents], $result, $result['type'] !== 'error', $started);

            return response()->json($result);
        }

        $intent = (array) ($cached['intent'] ?? []);
        $payloadHash = (string) ($cached['payload_hash'] ?? '');
        if ($tokenUserId !== (int) $user->id || $payloadHash === '' || ! hash_equals($payloadHash, $this->legacyPayloadHash($intent))) {
            return response()->json($this->response('error', 'Confirmation token is invalid.'), 422);
        }

        if ($intent === []) {
            return response()->json($this->response('error', 'Confirmation expired. Please run the command again.'), 422);
        }

        if (! isset($intent['payload']) || ! is_array($intent['payload'])) {
            $intent['payload'] = [];
        }
        if (! isset($intent['payload']['_flowcrew_confirmation_replay'])) {
            $intent['payload']['_flowcrew_confirmation_replay'] = [
                'via' => 'flowchat_confirm_cache',
                'consumed_at' => now()->toIso8601String(),
            ];
        }

        if (($intent['intent'] ?? '') === 'UPDATE_STATUS') {
            $actionHash = sha1((string) $user->id.'|'.json_encode($intent));
            $actionKey = sprintf('flowchat_action_%d_%s', (int) $user->id, $actionHash);
            if (Cache::has($actionKey)) {
                return response()->json($this->response('message', 'This action is already being processed.'));
            }
            Cache::put($actionKey, true, now()->addSeconds(8));
        }

        $legacyPack = [
            'parser_raw' => isset($cached['parser_raw']) && is_array($cached['parser_raw']) ? $cached['parser_raw'] : [],
            'normalized' => isset($cached['normalized']) && is_array($cached['normalized']) ? $cached['normalized'] : [],
        ];
        $crewResult = $this->flowCrewOrchestrator->handle(
            $user,
            $intent,
            $request,
            $legacyPack,
            (string) ($cached['user_message'] ?? ''),
        );
        $result = $crewResult->response;
        $result = $this->attachIntegrationPackToResultFromCache($result, $cached);
        $result = $this->flowAegis->applyLastMileIntervention($crewResult->trace, $result, $intent);
        $effectiveAegis = $crewResult->trace->flowAegisResult ?? $crewResult->flowAegis;
        $result = $this->attachFlowAegisToResponseData($result, $crewResult->trace, $effectiveAegis);
        $result = $this->maybeAttachFlowAegisSmoke($result, new FlowCrewResult($result, $crewResult->trace, $crewResult->context, $effectiveAegis));
        $this->writeLog($user->id, $message, $intent, $result, $result['type'] !== 'error', $started);

        return response()->json($result);
    }

    /**
     * @param  array{type: string, text: string, data: array<string, mixed>, actions: array<int, array<string, mixed>>}  $result
     * @param  array{intent:string,entity:string,entity_id:int|null,payload:array<string,mixed>,confidence:float}|null  $legacyIntent
     * @param  array{http_status?: int, execution_path?: string, payload_type?: string}|null  $flowAegisMeta
     * @return array{type: string, text: string, data: array<string, mixed>, actions: array<int, array<string, mixed>>}
     */
    private function mergeFlowChatEarlyExitAegis(
        Request $request,
        Employee $user,
        array &$pack,
        string $message,
        ?array $legacyIntent,
        array $result,
        ?array $flowAegisMeta = null,
    ): array {
        if (! (bool) config('flowaegis.enabled', true)) {
            return $result;
        }

        $legacy = $legacyIntent ?? [
            'intent' => 'UNKNOWN',
            'entity' => '',
            'entity_id' => null,
            'payload' => [],
            'confidence' => 0.0,
        ];

        $trace = new FlowCrewTrace;
        $trace->captureInput((int) $user->id, $message, $legacy, $pack);
        $context = new FlowCrewContext($user, $request, $pack, $legacy, $message, []);
        $trace->crewContext = $context;
        if (is_array($pack['normalized'] ?? null)) {
            $trace->normalizedPostIona = $pack['normalized'];
        }

        if ($flowAegisMeta === null) {
            $ptype = (string) ($result['type'] ?? '');
            $flowAegisMeta = [
                'http_status' => 200,
                'execution_path' => match ($ptype) {
                    'fallback' => 'fallback',
                    'confirmation' => 'selection',
                    default => 'no_execution',
                },
                'payload_type' => $ptype,
            ];
        }

        $result['flow_aegis_meta'] = $flowAegisMeta;
        $aegis = $this->flowAegis->assessWithoutExecutionAndFinalize($trace, $message, $legacy, $pack, $result);
        unset($result['flow_aegis_meta']);
        $result = $this->flowAegis->applyLastMileIntervention($trace, $result, $legacy);
        $aegis = $trace->flowAegisResult ?? $aegis;
        $result = $this->attachFlowAegisToResponseData($result, $trace, $aegis);

        return $this->maybeAttachFlowAegisSmoke($result, new FlowCrewResult($result, $trace, $context, $aegis));
    }

    /**
     * @param  array{type: string, text: string, data: array<string, mixed>, actions: array<int, array<string, mixed>>}  $result
     * @return array{type: string, text: string, data: array<string, mixed>, actions: array<int, array<string, mixed>>}
     */
    private function attachFlowAegisToResponseData(array $result, FlowCrewTrace $trace, ?FlowAegisResult $aegis): array
    {
        if ($aegis === null || ! (bool) config('flowaegis.attach_to_flowchat_responses', true)) {
            return $result;
        }

        $data = $result['data'] ?? [];
        if (! is_array($data)) {
            $data = [];
        }
        $data['flow_aegis'] = $aegis->toArray();
        if (is_array($trace->flowAegisSummary)) {
            $data['flow_aegis_summary'] = $trace->flowAegisSummary;
        }
        $result['data'] = $data;

        return $result;
    }

    /**
     * @param  array{type: string, text: string, data: array<string, mixed>, actions: array<int, array<string, mixed>>}  $result
     * @return array{type: string, text: string, data: array<string, mixed>, actions: array<int, array<string, mixed>>}
     */
    private function maybeAttachFlowAegisSmoke(array $result, FlowCrewResult $crewResult): array
    {
        if (! (bool) config('flowaegis.smoke_capture', false)) {
            return $result;
        }
        if (! app()->runningInConsole()) {
            return $result;
        }

        $data = $result['data'] ?? [];
        if (! is_array($data)) {
            $data = [];
        }
        $data['_flowaegis_smoke'] = [
            'trace' => $crewResult->trace->toArray(),
            'flow_aegis' => $crewResult->flowAegis?->toArray(),
        ];
        $result['data'] = $data;

        return $result;
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array{parser_raw: array<string, mixed>, normalized: array<string, mixed>, flow_intent?: mixed}  $pack
     * @return array<string, mixed>
     */
    private function attachIntegrationPack(array $data, array $pack): array
    {
        $data['parser_raw'] = $pack['parser_raw'];
        $data['normalized'] = $pack['normalized'];
        if (isset($pack['entity_resolution']) && is_array($pack['entity_resolution'])) {
            $data['entity_resolution'] = $pack['entity_resolution'];
        }
        foreach ($this->packObservabilitySlice($pack) as $k => $v) {
            $data[$k] = $v;
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $pack
     * @return array<string, mixed>
     */
    private function packObservabilitySlice(array $pack): array
    {
        $out = [];
        if (isset($pack['flowchat_control']) && is_array($pack['flowchat_control'])) {
            $out['flowchat_control'] = $pack['flowchat_control'];
        }
        if (array_key_exists('requires_confirmation', $pack)) {
            $out['requires_confirmation'] = (bool) $pack['requires_confirmation'];
        }
        $norm = $pack['normalized'] ?? null;
        if (is_array($norm) && array_key_exists('learning_logged', $norm)) {
            $out['learning_logged'] = (bool) $norm['learning_logged'];
        }

        return $out;
    }

    private function stampFlowchatControl(array &$pack, bool $blocked, bool $passedToKairon, string $reason): void
    {
        $pack['flowchat_control'] = [
            'blocked' => $blocked,
            'passed_to_kairon' => $passedToKairon,
            'reason' => $reason,
        ];
    }

    /**
     * Router pass-through: route valid commands to Kairon — FlowChat must not over-block.
     *
     * @param  array<string, mixed>  $pack
     */
    /**
     * Stable contract signals must be decided by Kairon — never dropped to FlowChat ignore/suggest fallback.
     *
     * @param  array<string, mixed>  $pack
     */
    private function normalizedContractForcesKaironPassThrough(array $pack): bool
    {
        $norm = $pack['normalized'] ?? null;
        if (! is_array($norm)) {
            return false;
        }

        if ($this->normalizedActionNonEmpty($norm)) {
            return true;
        }

        return isset($norm['intent_resolved']) && $norm['intent_resolved'] === true;
    }

    private function shouldPassThroughToKaironPack(array $pack, FlowIntentResult $flow): bool
    {
        $norm = $pack['normalized'] ?? null;
        if (! is_array($norm)) {
            return false;
        }

        $contractIntent = isset($norm['intent']) ? strtolower(trim((string) $norm['intent'])) : '';
        $hasAction = $this->normalizedActionNonEmpty($norm);
        $hasInvoiceLike = in_array($contractIntent, ['create_invoice', 'invoice'], true);
        $hasPayLike = in_array($contractIntent, ['record_payment', 'payment', 'payment_update'], true);
        $hasCreateLike = in_array($contractIntent, ['create_customer', 'create_job'], true);
        $contractStatusPath = ($contractIntent === 'update_status');

        $contractClassified = ($contractIntent !== '' && $contractIntent !== 'unknown')
            || $hasInvoiceLike
            || $hasPayLike
            || $hasCreateLike;

        if (! $contractClassified && ! $hasAction) {
            return false;
        }

        $hasMutating = $this->flowHasMutatingStatusOrPayment($flow);

        $hasExecutableSignal = $hasMutating
            || $hasAction
            || $hasInvoiceLike
            || $hasPayLike
            || $hasCreateLike
            || $contractStatusPath;

        if (! $hasExecutableSignal) {
            return false;
        }

        $er = $pack['entity_resolution'] ?? [];
        $entityResolved = is_array($er) && ! empty($er['resolved']);

        if ($hasMutating || $contractStatusPath) {
            if (! $entityResolved) {
                return false;
            }
        } else {
            if (! $entityResolved && ! $hasAction && ! $hasInvoiceLike && ! $hasPayLike && ! $hasCreateLike) {
                return false;
            }
        }

        $primary = strtoupper((string) ($flow->primaryIntentLabel() ?? ''));
        if ($primary === 'UNKNOWN' && ! $hasAction && ! $hasInvoiceLike && ! $hasPayLike && ! $hasMutating && ! $hasCreateLike) {
            return false;
        }
        if ($flow->intents === [] && ! $hasAction && ! $hasInvoiceLike && ! $hasPayLike && ! $hasCreateLike) {
            return false;
        }

        $raw = $pack['parser_raw'] ?? [];
        if (is_array($raw) && isset($raw['intent']) && strtoupper(trim((string) $raw['intent'])) === 'UNKNOWN') {
            if (! $hasAction && ! $contractClassified) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $pack
     */
    private function applyEntityOptionalToPack(array &$pack): void
    {
        if (! isset($pack['normalized']) || ! is_array($pack['normalized'])) {
            return;
        }
        $er = $pack['entity_resolution'] ?? [];
        $resolved = is_array($er) && ! empty($er['resolved']);
        $norm = &$pack['normalized'];
        $hasAction = isset($norm['normalized_action']) && is_string($norm['normalized_action']) && trim($norm['normalized_action']) !== '';
        if ($hasAction && ! $resolved) {
            $norm['entity_optional'] = true;
        }
    }

    /**
     * @param  array<string, mixed>  $norm
     */
    private function normalizedActionNonEmpty(array $norm): bool
    {
        $a = $norm['normalized_action'] ?? null;

        return is_string($a) && trim($a) !== '';
    }

    private function flowHasMutatingStatusOrPayment(FlowIntentResult $flow): bool
    {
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
     * @return array{intent: string, entity: string, entity_id: int|null, payload: array<string, mixed>, confidence: float}
     */
    private function syntheticDomainActionLegacy(array $pack, array $context): array
    {
        $norm = $pack['normalized'] ?? [];
        if (! is_array($norm)) {
            $norm = [];
        }
        $jid = 0;
        if (isset($norm['entities']['job_id']) && $norm['entities']['job_id'] !== '' && $norm['entities']['job_id'] !== null) {
            $jid = (int) $norm['entities']['job_id'];
        }
        if ($jid <= 0) {
            $jid = (int) ($context['job_id'] ?? 0);
        }

        return [
            'intent' => 'FLOW_DOMAIN_ACTION',
            'entity' => 'order',
            'entity_id' => $jid > 0 ? $jid : null,
            'payload' => [
                'normalized_action' => is_string($norm['normalized_action'] ?? null) ? (string) $norm['normalized_action'] : '',
            ],
            'confidence' => isset($norm['confidence']) && is_numeric($norm['confidence']) ? (float) $norm['confidence'] : 0.75,
        ];
    }

    /**
     * When the integration contract already names a domain intent (invoice, payment, creates) but
     * FlowLogos produced no legacy intent row, still route through Kairon/Conductor using FLOW_DOMAIN_ACTION.
     *
     * @param  array<string, mixed>  $pack
     * @param  array{thread_id?: int, job_id?: int|null, user_id: int}  $context
     * @return array{intent: string, entity: string, entity_id: int|null, payload: array<string, mixed>, confidence: float}
     */
    private function syntheticDomainActionLegacyFromContract(array $pack, array $context): array
    {
        $base = $this->syntheticDomainActionLegacy($pack, $context);
        $norm = $pack['normalized'] ?? [];
        $contract = is_array($norm) ? strtolower(trim((string) ($norm['intent'] ?? ''))) : '';
        if ($contract === 'invoice') {
            $contract = 'create_invoice';
        }
        $base['payload']['normalized_action'] = $contract;

        return $base;
    }

    /**
     * @param  array<string, mixed>  $norm
     */
    private function normalizedContractSupportsSyntheticFlowDomain(array $norm): bool
    {
        $contract = strtolower(trim((string) ($norm['intent'] ?? '')));

        return in_array($contract, [
            'create_invoice',
            'invoice',
            'record_payment',
            'payment',
            'payment_update',
            'create_customer',
            'create_job',
        ], true);
    }

    /**
     * Non-blocking UX hint: ambiguity signal for clients; execution still reaches Kairon.
     *
     * @param  array<string, mixed>  $pack
     */
    private function shouldAttachSoftConfirmHint(string $message, array $pack, FlowIntentResult $flow): bool
    {
        $lower = mb_strtolower($message);
        $hedges = [
            'maybe', 'probably', 'seems', 'not sure', 'unsure', 'looks like',
            'i think', 'i guess', 'might ', 'could be', 'perhaps', 'kind of', 'sort of',
        ];
        foreach ($hedges as $h) {
            if (str_contains($lower, $h)) {
                return true;
            }
        }
        $norm = $pack['normalized'] ?? [];
        if (is_array($norm) && isset($norm['confidence']) && is_numeric($norm['confidence'])) {
            if ((float) $norm['confidence'] < 0.6) {
                return true;
            }
        }
        if ($flow->overallConfidence < 0.6) {
            return true;
        }

        return false;
    }

    /**
     * @param  array{type: string, text: string, data?: array<string, mixed>, actions?: array<int, array<string, mixed>>}  $body
     * @param  array<string, mixed>  $pack
     * @return array{type: string, text: string, data?: array<string, mixed>, actions?: array<int, array<string, mixed>>}
     */
    private function mergePackObservabilityIntoResponse(array $body, array $pack): array
    {
        $data = isset($body['data']) && is_array($body['data']) ? $body['data'] : [];
        foreach ($this->packObservabilitySlice($pack) as $k => $v) {
            $data[$k] = $v;
        }
        $body['data'] = $data;

        return $body;
    }

    /**
     * @param  array{type: string, text: string, data: array<string, mixed>, actions: array<int, array<string, mixed>>}  $result
     * @param  array{parser_raw: array<string, mixed>, normalized: array<string, mixed>, flow_intent?: mixed}  $pack
     * @return array{type: string, text: string, data: array<string, mixed>, actions: array<int, array<string, mixed>>}
     */
    private function attachIntegrationPackToResult(array $result, array $pack): array
    {
        $data = isset($result['data']) && is_array($result['data']) ? $result['data'] : [];
        $result['data'] = $this->attachIntegrationPack($data, $pack);

        return $result;
    }

    /**
     * @param  array{type: string, text: string, data: array<string, mixed>, actions: array<int, array<string, mixed>>}  $result
     * @param  array<string, mixed>  $cached
     */
    private function attachIntegrationPackToResultFromCache(array $result, array $cached): array
    {
        $pr = $cached['parser_raw'] ?? null;
        $norm = $cached['normalized'] ?? null;
        if (! is_array($pr) || ! is_array($norm)) {
            return $result;
        }

        $pack = ['parser_raw' => $pr, 'normalized' => $norm];
        if (isset($cached['entity_resolution']) && is_array($cached['entity_resolution'])) {
            $pack['entity_resolution'] = $cached['entity_resolution'];
        }
        if (isset($cached['flowchat_control']) && is_array($cached['flowchat_control'])) {
            $pack['flowchat_control'] = $cached['flowchat_control'];
        }
        if (array_key_exists('requires_confirmation', $cached)) {
            $pack['requires_confirmation'] = (bool) $cached['requires_confirmation'];
        }

        return $this->attachIntegrationPackToResult($result, $pack);
    }

    /** @param array<string,mixed> $data @param array<int,array<string,mixed>> $actions */
    private function response(string $type, string $text, array $data = [], array $actions = [], string $confirmToken = ''): array
    {
        $out = [
            'type' => $type,
            'text' => $text,
            'data' => $data,
            'actions' => $actions,
        ];
        if ($confirmToken !== '') {
            $out['confirm_token'] = $confirmToken;
        }

        return $out;
    }

    /** @param array<string,mixed> $intent @param array<string,mixed> $result */
    private function writeLog(int $userId, string $message, array $intent, array $result, bool $ok, float $started): void
    {
        $latencyMs = (int) round((microtime(true) - $started) * 1000);
        $this->auditLogger->write($userId, $message, $intent + ['result_type' => $result['type'] ?? 'unknown'], $ok, $latencyMs);
    }

    private function confirmKey(int $userId, string $token): string
    {
        return sprintf('flowchat:confirm:%d:%s', $userId, $token);
    }

    /**
     * @param  array<string, mixed>  $intent
     */
    private function pitchSummaryForIntent(array $intent, FlowIntentResult $flow): string
    {
        $parts = $flow->suggestions();
        if ($parts !== []) {
            return implode(' ', $parts).' Confirm to run this action.';
        }

        $raw = trim((string) ($intent['intent'] ?? ''));
        $label = $raw !== '' ? str_replace('_', ' ', strtolower($raw)) : 'this action';

        return 'You are about to run: '.$label.'. Confirm to execute.';
    }

    /**
     * @param  array<string, mixed>  $intent
     */
    private function legacyPayloadHash(array $intent): string
    {
        $stable = [
            'intent' => (string) ($intent['intent'] ?? ''),
            'entity' => (string) ($intent['entity'] ?? ''),
            'entity_id' => (int) ($intent['entity_id'] ?? 0),
            'payload' => (array) ($intent['payload'] ?? []),
        ];

        return hash('sha256', (string) json_encode($stable));
    }
}
