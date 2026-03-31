<?php

declare(strict_types=1);

namespace App\Services\Flow;

use App\DTOs\Flow\FlowIntentResult;
use App\Models\FlowIntent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class FlowIntentRecorder
{
    public function syncFromResult(int $messageId, int $threadId, ?int $jobId, FlowIntentResult $result): void
    {
        if (! Schema::hasTable('flow_intents') || $result->intents === []) {
            return;
        }

        DB::transaction(function () use ($messageId, $threadId, $jobId, $result): void {
            FlowIntent::query()->where('message_id', $messageId)->delete();

            foreach ($result->intents as $intent) {
                FlowIntent::query()->create([
                    'message_id' => $messageId,
                    'thread_id' => $threadId,
                    'job_id' => $jobId,
                    'intent_type' => (string) ($intent['type'] ?? ''),
                    'data' => $intent['data'] ?? [],
                    'parsed_payload' => $result->raw,
                    'confidence' => (float) ($intent['confidence'] ?? 0.0),
                    'source' => $result->source,
                    'execution_status' => 'pending',
                ]);
            }
        });
    }
}
