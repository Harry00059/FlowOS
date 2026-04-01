<?php

declare(strict_types=1);

namespace App\Services\Flow;

use App\Services\FlowCrew\UnauthorizedExecutionPathException;
use Illuminate\Support\Facades\Log;

/**
 * Ensures Aeron-routed executors only run with a Kairon execution seal stamped on the intent payload.
 */
final class ExecutionSealAssertion
{
    /**
     * @param  array{intent:string,entity:string,entity_id:int|null,payload:array<string,mixed>,confidence:float}  $intent
     */
    public static function assertPayloadSealApproved(array $intent): void
    {
        $payload = $intent['payload'] ?? null;
        $seal = is_array($payload) ? ($payload['_seal'] ?? null) : null;
        $approved = is_array($seal) && ! empty($seal['approved']);

        if ($approved) {
            return;
        }

        if (! (bool) config('flowcrew.strict_mode', true)) {
            Log::warning('flowcrew.executor_without_payload_seal', [
                'intent' => $intent['intent'] ?? null,
            ]);

            return;
        }

        throw UnauthorizedExecutionPathException::missingSeal();
    }
}
