<?php

declare(strict_types=1);

namespace App\Services\Kairon;

use App\Services\Flow\ExecutionSealAssertion;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Re-entrancy-safe seal: only code running inside runAuthorized() may touch sealed mutators.
 */
final class KaironExecutionSeal
{
    private int $depth = 0;

    private ?string $activeScopeId = null;

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public function runAuthorized(callable $callback, ?string $scopeId = null): mixed
    {
        if ($this->depth === 0) {
            $this->activeScopeId = $scopeId ?? (string) Str::ulid();
        }

        $this->depth++;
        try {
            return $callback();
        } finally {
            $this->depth--;
            if ($this->depth <= 0) {
                $this->activeScopeId = null;
            }
        }
    }

    public function assertAuthorizedExecution(): void
    {
        if (! $this->strictEnabled()) {
            return;
        }
        if ($this->depth <= 0) {
            Log::warning('kairon.BYPASS_ATTEMPT', [
                'scope_id' => $this->activeScopeId,
                'strict_mode' => true,
                'message' => 'Mutation attempted without active Kairon execution seal.',
            ]);
            throw KaironBypassException::bypassAttempt();
        }
    }

    public function isArmed(): bool
    {
        return $this->depth > 0;
    }

    public function scopeId(): ?string
    {
        return $this->activeScopeId;
    }

    /**
     * Stamp payload so downstream executors can assert {@see ExecutionSealAssertion}
     * before performing work (FlowCrew v1.1).
     *
     * @param  array{intent:string,entity:string,entity_id:int|null,payload:array<string,mixed>,confidence:float}  $legacyIntent
     */
    public function stampLegacyIntentForExecution(array &$legacyIntent): void
    {
        if (! isset($legacyIntent['payload']) || ! is_array($legacyIntent['payload'])) {
            $legacyIntent['payload'] = [];
        }

        $legacyIntent['payload']['_seal'] = [
            'approved' => true,
            'seal_id' => (string) Str::ulid(),
            'timestamp' => now()->toIso8601String(),
        ];
    }

    private function strictEnabled(): bool
    {
        if (config()->has('kairon.strict_mode')) {
            return (bool) config('kairon.strict_mode');
        }

        return (bool) config('kairon.strict', true);
    }
}
