<?php

declare(strict_types=1);

namespace App\Services\Lyra;

use App\Models\LyraEvent;
use App\Services\FlowCrew\FlowCrewTrace;

/**
 * One primary FlowCrew execution row per orchestrator handle (observe-only).
 */
final class LyraTruthRecorder implements LyraTruthRecorderContract
{
    public function __construct(
        private readonly LyraEventStore $store,
    ) {}

    public function record(FlowCrewTrace $trace): void
    {
        if (! (bool) config('lyra.enabled', true)) {
            return;
        }

        $legacyIntent = [];
        if (isset($trace->input['legacy_intent']) && is_array($trace->input['legacy_intent'])) {
            $legacyIntent = $trace->input['legacy_intent'];
        }

        $response = $trace->lyraResponseSnapshot ?? [];

        $flowTraceId = $trace->flowTraceId;
        if ($flowTraceId === '') {
            $flowTraceId = null;
        }

        $entityId = $legacyIntent['entity_id'] ?? null;
        if (is_numeric($entityId)) {
            $entityId = (int) $entityId;
        } else {
            $entityId = null;
        }

        $entity = isset($legacyIntent['entity']) ? (string) $legacyIntent['entity'] : null;
        if ($entity === '') {
            $entity = null;
        }

        $intent = (string) ($trace->intentAfterIona ?? $trace->traceOriginalIntent ?? ($legacyIntent['intent'] ?? ''));

        $actorId = $trace->crewContext !== null ? (int) $trace->crewContext->user->id : null;

        $executionStatus = $this->mapExecutionStatus($trace, $response);

        $outputsFull = [
            'trace' => $trace->toArray(),
            'response' => $response,
        ];

        $outputsSmall = $this->buildOutputsSmall(
            $trace,
            $response,
            $flowTraceId,
            $intent,
            $executionStatus,
            $entity,
            $entityId,
            $actorId
        );

        $sequenceNo = null;
        if ($flowTraceId !== null && $flowTraceId !== '') {
            $max = LyraEvent::query()->where('flow_trace_id', $flowTraceId)->max('sequence_no');
            $sequenceNo = is_numeric($max) ? ((int) $max) + 1 : 1;
        }

        $confidence = $this->mapConfidence($legacyIntent);

        $this->store->insert(
            eventType: LyraEventType::EXECUTION_EVENT,
            flowTraceId: $flowTraceId,
            intent: $intent,
            entity: $entity,
            entityId: $entityId,
            actorType: 'employee',
            actorId: $actorId,
            inputs: $trace->input,
            outputsFull: $outputsFull,
            executionStatus: $executionStatus,
            metadata: [
                'trace_execution_status' => $trace->executionStatus,
                'kairon_status' => $trace->kaironStatus,
            ],
            outputsSmall: $outputsSmall,
            sequenceNo: $sequenceNo,
            parentEventId: null,
            source: 'user',
            confidence: $confidence,
        );
    }

    /**
     * @param  array<string, mixed>  $response
     * @return array<string, mixed>
     */
    private function buildOutputsSmall(
        FlowCrewTrace $trace,
        array $response,
        ?string $flowTraceId,
        string $intent,
        string $executionStatus,
        ?string $entity,
        ?int $entityId,
        ?int $actorId,
    ): array {
        $jobId = null;
        if ($entity !== null && str_contains(strtolower($entity), 'job') && $entityId !== null) {
            $jobId = $entityId;
        }

        return [
            'flow_trace_id' => $flowTraceId,
            'user_id' => $actorId,
            'intent' => $intent,
            'entity' => $entity,
            'entity_id' => $entityId,
            'job_id' => $jobId,
            'execution_status' => $executionStatus,
            'trace_execution_status' => $trace->executionStatus,
            'kairon_status' => $trace->kaironStatus,
            'aeron_invoked' => $trace->aeronInvoked,
            'response_type' => $response['type'] ?? null,
            'facets' => [
                LyraEventType::AERON_EXECUTION => (bool) $trace->aeronInvoked,
                LyraEventType::KAIRON_DECISION => $trace->kaironDecision !== null,
                LyraEventType::AEGIS_BLOCK => $trace->executionStatus === 'blocked'
                    || $trace->kaironStatus === 'blocked',
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $legacyIntent
     */
    private function mapConfidence(array $legacyIntent): string
    {
        $c = $legacyIntent['confidence'] ?? null;
        if (! is_numeric($c)) {
            return 'medium';
        }
        $v = (float) $c;
        if ($v >= 0.85) {
            return 'high';
        }
        if ($v >= 0.5) {
            return 'medium';
        }

        return 'low';
    }

    /**
     * @param  array<string, mixed>  $response
     */
    private function mapExecutionStatus(FlowCrewTrace $trace, array $response): string
    {
        $type = (string) ($response['type'] ?? '');

        if ($trace->executionStatus === 'error' || $type === 'error') {
            return 'failed';
        }

        if (in_array($trace->executionStatus, ['blocked', 'confirm'], true)) {
            return 'blocked';
        }

        return 'success';
    }
}
