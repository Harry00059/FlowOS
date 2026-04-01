<?php

declare(strict_types=1);

namespace App\Services\Lyra;

use App\Models\LyraEvent;
use Illuminate\Support\Facades\Log;
use Throwable;

final class LyraEventStore
{
    private const SOURCES = ['system', 'user', 'aegis', 'kairon', 'aeron', 'lyra'];

    private const CONFIDENCES = ['high', 'medium', 'low'];

    /**
     * @param  array<string, mixed>  $inputs
     * @param  array<string, mixed>  $outputsFull
     * @param  array<string, mixed>|null  $outputsSmall
     * @param  array<string, mixed>|null  $metadata
     */
    public function insert(
        string $eventType,
        ?string $flowTraceId,
        string $intent,
        ?string $entity,
        ?int $entityId,
        string $actorType,
        ?int $actorId,
        array $inputs,
        array $outputsFull,
        string $executionStatus,
        ?array $metadata = null,
        ?array $outputsSmall = null,
        ?int $sequenceNo = null,
        ?string $parentEventId = null,
        string $source = 'system',
        string $confidence = 'medium',
    ): void {
        if (! (bool) config('lyra.enabled', true)) {
            return;
        }

        if (! in_array($eventType, LyraEventType::all(), true)) {
            Log::warning('lyra.event_store_invalid_type', ['event_type' => $eventType]);

            return;
        }

        $sourceNorm = strtolower(trim($source));
        if (! in_array($sourceNorm, self::SOURCES, true)) {
            Log::warning('lyra.event_store_invalid_source', ['source' => $source]);

            return;
        }

        $confNorm = strtolower(trim($confidence));
        if (! in_array($confNorm, self::CONFIDENCES, true)) {
            Log::warning('lyra.event_store_invalid_confidence', ['confidence' => $confidence]);

            return;
        }

        if ($parentEventId !== null && $parentEventId !== '' && ! self::isUuid($parentEventId)) {
            Log::warning('lyra.event_store_invalid_parent');

            return;
        }
        if ($parentEventId === '') {
            $parentEventId = null;
        }

        try {
            $payload = [
                'flow_trace_id' => $flowTraceId !== null && $flowTraceId !== '' ? $flowTraceId : null,
                'event_type' => $eventType,
                'sequence_no' => $sequenceNo,
                'parent_event_id' => $parentEventId,
                'source' => $sourceNorm,
                'confidence' => $confNorm,
                'outputs_small' => $outputsSmall,
                'outputs_full' => $outputsFull,
                'intent' => $intent,
                'entity' => $entity,
                'entity_id' => $entityId,
                'actor_type' => $actorType,
                'actor_id' => $actorId,
                'inputs' => $inputs,
                'outputs' => $outputsFull,
                'execution_status' => $executionStatus,
                'metadata' => $metadata,
                'created_at' => now(),
            ];

            LyraEvent::query()->create($payload);
        } catch (Throwable $e) {
            Log::warning('lyra.event_store_failed', [
                'event_type' => $eventType,
                'message' => $e->getMessage(),
            ]);
        }
    }

    private static function isUuid(string $id): bool
    {
        return (bool) preg_match(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i',
            $id,
        );
    }
}
