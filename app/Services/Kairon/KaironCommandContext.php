<?php

declare(strict_types=1);

namespace App\Services\Kairon;

/**
 * Passive execution context (no behavior) — carried with commands for logging / policy.
 *
 * @param  array<string, mixed>  $financialContext
 * @param  array<string, mixed>  $previousState
 */
final readonly class KaironCommandContext
{
    public function __construct(
        public ?int $userId = null,
        public ?string $role = null,
        public string $source = 'ui',
        public array $financialContext = [],
        public array $previousState = [],
        public ?string $expectedStateVersion = null,
        public ?string $traceId = null,
        public ?string $decisionId = null,
    ) {}

    public static function forConductor(string $flowTraceId): self
    {
        return new self(source: 'conductor', traceId: $flowTraceId);
    }

    /**
     * @param  array<string, mixed>  $financial
     * @param  array<string, mixed>  $previousState
     */
    public static function chat(
        int $userId,
        string $role,
        array $financial = [],
        array $previousState = [],
        ?string $expectedStateVersion = null,
        ?string $traceId = null,
    ): self {
        return new self(
            userId: $userId,
            role: $role,
            source: 'chat',
            financialContext: $financial,
            previousState: $previousState,
            expectedStateVersion: $expectedStateVersion,
            traceId: $traceId,
        );
    }

    /**
     * @param  array<string, mixed>  $financial
     * @param  array<string, mixed>  $previousState
     */
    public static function ui(
        int $userId,
        string $role,
        array $financial = [],
        array $previousState = [],
        ?string $expectedStateVersion = null,
    ): self {
        return new self(
            userId: $userId,
            role: $role,
            source: 'ui',
            financialContext: $financial,
            previousState: $previousState,
            expectedStateVersion: $expectedStateVersion,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'user_id' => $this->userId,
            'role' => $this->role,
            'source' => $this->source,
            'financial_context' => $this->financialContext,
            'previous_state' => $this->previousState,
            'expected_state_version' => $this->expectedStateVersion,
            'trace_id' => $this->traceId,
            'decision_id' => $this->decisionId,
        ];
    }
}
