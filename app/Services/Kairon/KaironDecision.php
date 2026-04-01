<?php

declare(strict_types=1);

namespace App\Services\Kairon;

/**
 * Kairon gate outcome (JSON-serializable for APIs / logs).
 */
final class KaironDecision
{
    public const STATUS_APPROVED = 'approved';

    public const STATUS_BLOCKED = 'blocked';

    public const STATUS_REQUIRES_CONFIRMATION = 'requires_confirmation';

    /**
     * @param  list<string>  $warnings
     * @param  array<string, mixed>  $meta  Optional structured context (e.g. FlowAegis scores); omitted from serializations when empty
     */
    public function __construct(
        public readonly string $status,
        public readonly string $reason = '',
        public readonly array $warnings = [],
        public readonly array $meta = [],
    ) {}

    public static function approved(string $reason = '', array $warnings = []): self
    {
        return new self(self::STATUS_APPROVED, $reason, $warnings, []);
    }

    public static function blocked(string $reason, array $warnings = []): self
    {
        return new self(self::STATUS_BLOCKED, $reason, $warnings, []);
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    public static function requiresConfirmation(string $reason, array $warnings = [], array $meta = []): self
    {
        return new self(self::STATUS_REQUIRES_CONFIRMATION, $reason, $warnings, $meta);
    }

    public function isApproved(): bool
    {
        return $this->status === self::STATUS_APPROVED;
    }

    /** Whether execution must pause for explicit user confirmation (Kairon / FlowAegis soft enforcement). */
    public function needsConfirmation(): bool
    {
        return $this->status === self::STATUS_REQUIRES_CONFIRMATION;
    }

    /**
     * @return array{status: string, reason: string, warnings: list<string>, meta?: array<string, mixed>}
     */
    public function toArray(): array
    {
        $out = [
            'status' => $this->status,
            'reason' => $this->reason,
            'warnings' => array_values($this->warnings),
        ];
        if ($this->meta !== []) {
            $out['meta'] = $this->meta;
        }

        return $out;
    }
}
