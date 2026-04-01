<?php

declare(strict_types=1);

namespace App\Services\Kairon;

use App\Services\Kairon\Commands\KaironCommand;
use Illuminate\Support\Facades\Log;

final class KaironDecisionLogger
{
    public function log(
        KaironDecision $decision,
        KaironCommand $command,
        ?KaironCommandContext $context,
        string $decisionId,
        array $extra = [],
    ): void {
        $ctx = $context?->toArray() ?? [];

        $statusLabel = match ($decision->status) {
            KaironDecision::STATUS_REQUIRES_CONFIRMATION => 'confirm',
            KaironDecision::STATUS_APPROVED => 'approved',
            default => 'blocked',
        };

        $payload = array_merge([
            'trace_id' => $ctx['trace_id'] ?? null,
            'decision_id' => $decisionId,
            'command' => $command::class,
            'status' => $statusLabel,
            'reason' => $decision->reason,
            'warnings' => $decision->warnings,
            'user_id' => $ctx['user_id'] ?? null,
            'role' => $ctx['role'] ?? null,
            'source' => $ctx['source'] ?? 'unknown',
            'financial' => $ctx['financial_context'] ?? [],
            'timestamp' => now()->toIso8601String(),
            'kairon_status' => $decision->status,
        ], $extra);

        Log::channel(config('kairon.log_channel', 'stack'))->info('kairon.decision', $payload);
    }
}
