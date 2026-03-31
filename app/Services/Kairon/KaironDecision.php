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
     */
    public function __construct(
        public readonly string $status,
        public readonly string $reason = '',
        public readonly array $warnings = [],
    ) {}

    public static function approved(string $reason = '', array $warnings = []): self
    {
        return new self(self::STATUS_APPROVED, $reason, $warnings);
    }

    public static function blocked(string $reason, array $warnings = []): self
    {
        return new self(self::STATUS_BLOCKED, $reason, $warnings);
    }

    public static function requiresConfirmation(string $reason, array $warnings = []): self
    {
        return new self(self::STATUS_REQUIRES_CONFIRMATION, $reason, $warnings);
    }

    public function isApproved(): bool
    {
        return $this->status === self::STATUS_APPROVED;
    }

    /**
     * @return array{status: string, reason: string, warnings: list<string>}
     */
    public function toArray(): array
    {
        return [
            'status' => $this->status,
            'reason' => $this->reason,
            'warnings' => array_values($this->warnings),
        ];
    }
}
