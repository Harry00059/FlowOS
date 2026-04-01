<?php

declare(strict_types=1);

namespace App\Services\Flow;

use App\Models\Employee;
use App\Models\FlowIntent;
use App\Models\FlowIntentAction;
use App\Services\FlowchatEmbedService;
use App\Services\FlowCrew\FlowCrewOrchestrator;
use App\Services\FlowLogos\IntentValidator;
use App\Services\Kairon\KaironDecision;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

final class FlowMultiIntentExecutor
{
    public function __construct(
        private readonly FlowIntentService $flowIntentService,
        private readonly IntentValidator $validator,
        private readonly FlowchatEmbedService $flowchatEmbedService,
        private readonly FlowCrewOrchestrator $flowCrewOrchestrator,
    ) {}

    /**
     * Run intents sequentially; mutating failures do not abort the chain unless all fail.
     *
     * @param  list<array{type: string, data: array<string, mixed>, confidence: float}>  $intents
     * @param  array{thread_id?: int, job_id?: int|null, user_id: int, message_id?: int|null}  $context
     * @param  array<string, mixed>  $pack  Must include parser_raw + normalized when available (FlowChat / embed)
     * @return array{type: string, text: string, data: array<string, mixed>, actions: list<array<string, mixed>>}
     */
    public function executeIntents(Employee $user, array $intents, array $context, Request $request, string $rawMessage = '', array $pack = []): array
    {
        $intents = $this->flowIntentService->sortIntentsForExecution($intents);

        $strict = config('kairon.multi_intent_mode', 'strict') === 'strict';

        if ($strict) {
            $preflight = $this->strictPreflight($user, $intents, $context, $request, $rawMessage, $pack);
            if ($preflight !== null) {
                return $preflight;
            }
        }

        $lines = [];
        $anySuccess = false;
        $lastActions = [];
        $feedbackLines = [];

        foreach ($intents as $intent) {
            $legacy = $this->flowIntentService->intentRowToLegacy($intent, $context);
            if ($legacy === null) {
                $this->persistAction($context, $intent, 'failed', 'unsupported_intent');
                $lines[] = sprintf('Skipped %s: unsupported.', (string) ($intent['type'] ?? ''));

                continue;
            }

            $check = $this->validator->validate($user, $legacy);
            if (! ($check['ok'] ?? false)) {
                $err = (string) ($check['error'] ?? 'validation failed');
                $this->persistAction($context, $intent, 'failed', $err);
                $lines[] = $err;

                continue;
            }

            try {
                if (($legacy['intent'] ?? '') === 'PAYMENT_UPDATE') {
                    $this->persistAction($context, $intent, 'skipped', 'payment_not_applied_in_chat');
                    $lines[] = 'Payment note saved; billing was not changed from chat.';
                    $ps = (string) ($legacy['payload']['payment_status'] ?? '');
                    $feedbackLines[] = match ($ps) {
                        'paid' => '💰 Payment marked as Paid',
                        'advance_paid' => '💰 Payment marked as advance paid',
                        'unpaid' => '💰 Payment noted as unpaid (billing unchanged in chat).',
                        '' => '💰 Payment update noted (billing unchanged in chat).',
                        default => sprintf('💰 Payment marked as %s (billing unchanged in chat).', $ps),
                    };

                    continue;
                }

                $subPack = $this->conductorPackForIntent($intent, $legacy, $pack);
                $response = $this->flowCrewOrchestrator->handle($user, $legacy, $request, $subPack, $rawMessage)->response;
                $ok = ($response['type'] ?? '') !== 'error';
                if ($ok) {
                    $anySuccess = true;
                    $lines[] = (string) ($response['text'] ?? 'Done.');
                    $lastActions = isset($response['actions']) && is_array($response['actions']) ? $response['actions'] : [];
                    $this->persistAction($context, $intent, 'success', null);
                    if (($legacy['intent'] ?? '') === 'UPDATE_STATUS') {
                        $st = (string) ($legacy['payload']['status'] ?? '');
                        if ($st !== '') {
                            $feedbackLines[] = sprintf('✅ Status updated to %s', $st);
                        }
                    }
                } else {
                    $lines[] = (string) ($response['text'] ?? 'Failed.');
                    $this->persistAction($context, $intent, 'failed', (string) ($response['text'] ?? ''));
                }
            } catch (\Throwable $e) {
                report($e);
                $this->persistAction($context, $intent, 'failed', $e->getMessage());
                $lines[] = 'Unexpected error on intent '.$intent['type'].'.';
            }
        }

        $text = implode(' ', array_filter($lines, static fn (string $s): bool => $s !== ''));

        $threadId = (int) ($context['thread_id'] ?? 0);
        if ($threadId > 0 && $feedbackLines !== []) {
            $this->flowchatEmbedService->appendSystemThreadMessage(
                $threadId,
                implode("\n", $feedbackLines)
            );
        }

        return [
            'type' => $anySuccess ? 'message' : 'error',
            'text' => $text !== '' ? $text : 'No actions completed.',
            'data' => [],
            'actions' => $lastActions,
        ];
    }

    /**
     * @param  list<array{type: string, data: array<string, mixed>, confidence: float}>  $intents
     * @param  array{thread_id?: int, job_id?: int|null, user_id: int, message_id?: int|null}  $context
     * @param  array<string, mixed>  $pack
     * @return ?array{type: string, text: string, data: array<string, mixed>, actions: list<array<string, mixed>>}
     */
    private function strictPreflight(
        Employee $user,
        array $intents,
        array $context,
        Request $request,
        string $rawMessage,
        array $pack,
    ): ?array {
        $safeTypes = [];

        foreach ($intents as $intent) {
            $legacy = $this->flowIntentService->intentRowToLegacy($intent, $context);
            if ($legacy === null) {
                continue;
            }
            $type = (string) ($intent['type'] ?? '');

            if (($legacy['intent'] ?? '') === 'PAYMENT_UPDATE') {
                continue;
            }

            $check = $this->validator->validate($user, $legacy);
            if (! ($check['ok'] ?? false)) {
                return $this->strictBlockedResponse(
                    $type !== '' ? $type : 'unknown',
                    (string) ($check['error'] ?? 'validation failed'),
                    $safeTypes
                );
            }

            if (in_array((string) ($legacy['intent'] ?? ''), ['GET_ORDERS', 'GET_PENDING', 'GET_INVOICES'], true)) {
                continue;
            }

            $subPack = $this->conductorPackForIntent($intent, $legacy, $pack);
            $decision = $this->flowCrewOrchestrator->preflight($user, $legacy, $request, $subPack, $rawMessage);
            if ($decision->isApproved()) {
                $safeTypes[] = $type;

                continue;
            }

            return $this->strictBlockedResponse(
                $type !== '' ? $type : 'unknown',
                $decision->reason !== '' ? $decision->reason : 'Kairon blocked intent.',
                $safeTypes,
                $decision
            );
        }

        return null;
    }

    /**
     * @param  list<string>  $safeActions
     * @return array{type: string, text: string, data: array<string, mixed>, actions: list<array<string, mixed>>}
     */
    private function strictBlockedResponse(
        string $failedIntent,
        string $message,
        array $safeActions,
        ?KaironDecision $decision = null,
    ): array {
        $k = $decision?->toArray();

        return [
            'type' => 'error',
            'text' => $message,
            'data' => array_merge(
                [
                    'status' => 'blocked',
                    'failed_intent' => $failedIntent,
                    'safe_actions' => array_values($safeActions),
                ],
                $k !== null ? ['kairon' => $k] : []
            ),
            'actions' => [],
        ];
    }

    /**
     * @param  array{type: string, data: array<string, mixed>, confidence: float}  $intent
     */
    private function persistAction(array $context, array $intent, string $status, ?string $reason): void
    {
        $messageId = (int) ($context['message_id'] ?? 0);
        if ($messageId <= 0 || ! Schema::hasTable('flow_intents')) {
            return;
        }

        $row = FlowIntent::query()
            ->where('message_id', $messageId)
            ->where('intent_type', (string) ($intent['type'] ?? ''))
            ->first();

        if ($row === null) {
            return;
        }

        FlowIntentAction::query()->create([
            'flow_intent_id' => $row->id,
            'status' => $status,
            'reason' => $reason,
            'meta' => [],
        ]);

        $row->execution_status = match ($status) {
            'success' => 'success',
            'skipped' => 'skipped',
            default => 'failed',
        };
        $row->save();
    }

    /**
     * Build a FlowConductor-sized pack slice for one intent in a multi-intent confirmation.
     *
     * @param  array{type: string, data: array<string, mixed>, confidence: float}  $intent
     * @param  array{intent:string,entity:string,entity_id:int|null,payload:array<string,mixed>,confidence:float}  $legacy
     * @param  array<string, mixed>  $pack
     * @return array{normalized: array<string, mixed>, parser_raw?: array<string, mixed>}
     */
    private function conductorPackForIntent(array $intent, array $legacy, array $pack): array
    {
        $parserRaw = isset($pack['parser_raw']) && is_array($pack['parser_raw']) ? $pack['parser_raw'] : [];
        $flags = isset($parserRaw['flags']) && is_array($parserRaw['flags'])
            ? array_values(array_map('strval', $parserRaw['flags']))
            : [];
        $unknown = isset($parserRaw['unknown_tokens']) && is_array($parserRaw['unknown_tokens'])
            ? array_values(array_map('strval', $parserRaw['unknown_tokens']))
            : [];

        $type = (string) ($intent['type'] ?? '');
        $contractIntent = match ($type) {
            'UPDATE_STATUS' => 'update_status',
            'PAYMENT_UPDATE' => 'payment_update',
            default => 'unknown',
        };

        $entities = [];
        $jid = (int) ($legacy['entity_id'] ?? 0);
        if ($jid > 0) {
            $entities['job_id'] = (string) $jid;
        }

        $status = null;
        $payment = ['status' => null, 'amount' => null, 'mode' => null];
        if ($type === 'UPDATE_STATUS') {
            $status = (string) ($legacy['payload']['status'] ?? '');
        }
        if ($type === 'PAYMENT_UPDATE') {
            $ps = (string) ($legacy['payload']['payment_status'] ?? '');
            $payment['status'] = $ps !== '' ? $ps : null;
            $mode = $legacy['payload']['mode'] ?? null;
            $payment['mode'] = is_string($mode) && $mode !== '' ? $mode : null;
            $amt = $legacy['payload']['amount'] ?? null;
            if (is_numeric($amt)) {
                $payment['amount'] = (float) $amt;
            }
        }

        $normalized = [
            'intent' => $contractIntent,
            'entities' => $entities,
            'status' => $status,
            'payment' => $payment,
            'flags' => $flags,
            'unknown_tokens' => $unknown,
            'confidence' => max(0.0, min(1.0, (float) ($intent['confidence'] ?? 0.75))),
        ];

        $out = ['normalized' => $normalized];
        if ($parserRaw !== []) {
            $out['parser_raw'] = $parserRaw;
        }

        return $out;
    }
}
