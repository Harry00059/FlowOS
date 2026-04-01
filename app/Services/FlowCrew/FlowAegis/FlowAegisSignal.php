<?php

declare(strict_types=1);

namespace App\Services\FlowCrew\FlowAegis;

/**
 * @phpstan-type Phase 'pre_intent'|'post_iona'|'pre_execution_guard'|'kairon'|'post_execution'|'post_execution_guard'
 * @phpstan-type Severity 'low'|'medium'|'high'
 */
final class FlowAegisSignal
{
    public const SEVERITY_LOW = 'low';

    public const SEVERITY_MEDIUM = 'medium';

    public const SEVERITY_HIGH = 'high';

    /**
     * @param  Phase  $phase
     * @param  array<string, mixed>|null  $meta  Optional structured payload (e.g. truth_violation subtype).
     */
    public function __construct(
        public readonly string $type,
        public readonly string $severity,
        public readonly float $confidence,
        public readonly string $message,
        public readonly string $phase,
        public readonly ?array $meta = null,
    ) {}

    /**
     * @return array{type: string, severity: string, confidence: float, message: string, phase: string, meta?: array<string, mixed>}
     */
    public function toArray(): array
    {
        $base = [
            'type' => $this->type,
            'severity' => $this->severity,
            'confidence' => $this->confidence,
            'message' => $this->message,
            'phase' => $this->phase,
        ];
        if ($this->meta !== null) {
            $base['meta'] = $this->meta;
        }

        return $base;
    }
}
