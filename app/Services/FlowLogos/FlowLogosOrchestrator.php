<?php

declare(strict_types=1);

namespace App\Services\FlowLogos;

use App\DTOs\FlowLogos\FlowLogosMessageContext;
use App\Models\FlowLogosLog;
use App\Services\Flow\FlowIntentService;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

final class FlowLogosOrchestrator
{
    public function __construct(
        private readonly ActionabilityFilterService $actionabilityFilter,
        private readonly FlowIntentService $flowIntent,
        private readonly ConfidenceEngine $confidenceEngine,
        private readonly ActionSafetyGuard $safetyGuard,
    ) {}

    public function process(FlowLogosMessageContext $context): void
    {
        // FlowLogos pipeline = analytics / audit only. Execution truth lives in FlowIntent + FlowMultiIntentExecutor.
        // Single interpretation path (no duplicate keyword parsing here).
        $actionability = $this->actionabilityFilter->classify($context->text);
        $flowResult = $this->flowIntent->processMessage($context->text, [
            'thread_id' => $context->threadId,
            'job_id' => null,
            'user_id' => $context->senderId,
        ]);
        $parsed = [
            'intent' => $flowResult->primaryIntentLabel(),
            'score' => (int) round($flowResult->overallConfidence * 100),
            'unknown_words' => $flowResult->unknownTokens(),
        ];

        $mode = (string) config('flowlogos.mode', 'log_only');
        $confidence = $this->confidenceEngine->score($actionability, $parsed);
        $safety = $this->safetyGuard->check($mode, $parsed);
        $decision = $this->finalDecision($actionability, $confidence, $mode, (bool) $safety['allowed']);

        $payload = [
            'thread_id' => $context->threadId,
            'message_id' => $context->messageId,
            'sender_id' => $context->senderId,
            'sender_role' => $context->senderRole,
            'mode' => $mode,
            'actionability' => $actionability,
            'intent' => $parsed['intent'],
            'confidence' => $confidence,
            'unknown_words' => $parsed['unknown_words'],
            'decision' => $decision,
            'safety_allowed' => $safety['allowed'],
            'safety_reasons' => $safety['reasons'],
            'flow_source' => $flowResult->source,
            'flow_tier' => $flowResult->tier(),
        ];

        Log::channel(config('logging.default'))->info('flowlogos.pipeline.result', $payload);
        $this->persistAudit($payload);
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function persistAudit(array $payload): void
    {
        if (! (bool) config('flowlogos.persist_to_db', true)) {
            return;
        }

        if (! Schema::hasTable('flowlogos_logs')) {
            return;
        }

        try {
            FlowLogosLog::query()->create([
                'thread_id' => (int) ($payload['thread_id'] ?? 0),
                'message_id' => (int) ($payload['message_id'] ?? 0),
                'sender_id' => (int) ($payload['sender_id'] ?? 0),
                'sender_role' => (string) ($payload['sender_role'] ?? ''),
                'mode' => (string) ($payload['mode'] ?? 'log_only'),
                'actionability' => (string) ($payload['actionability'] ?? 'ignore'),
                'intent' => $payload['intent'] !== null ? (string) $payload['intent'] : null,
                'confidence' => max(0, min(100, (int) ($payload['confidence'] ?? 0))),
                'decision' => (string) ($payload['decision'] ?? 'ignore'),
                'unknown_words' => (array) ($payload['unknown_words'] ?? []),
                'meta' => [
                    'safety_allowed' => (bool) ($payload['safety_allowed'] ?? false),
                    'safety_reasons' => array_values((array) ($payload['safety_reasons'] ?? [])),
                    'flow_source' => (string) ($payload['flow_source'] ?? ''),
                    'flow_tier' => (string) ($payload['flow_tier'] ?? ''),
                ],
            ]);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    private function finalDecision(string $actionability, int $score, string $mode, bool $safetyAllowed): string
    {
        if ($actionability === 'ignore' || $score < 35) {
            return 'ignore';
        }

        if ($mode === 'log_only') {
            return 'log';
        }

        if (! $safetyAllowed) {
            return 'reject';
        }

        if ($score < 75) {
            return 'suggest';
        }

        return in_array($mode, ['assist', 'auto'], true) ? 'execute_candidate' : 'suggest';
    }
}
