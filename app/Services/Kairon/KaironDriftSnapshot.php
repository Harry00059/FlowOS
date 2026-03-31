<?php

declare(strict_types=1);

namespace App\Services\Kairon;

/**
 * Lightweight state captured at decision time for drift checks before execution.
 *
 * @param  array<string, mixed>  $payload
 */
final readonly class KaironDriftSnapshot
{
    public function __construct(
        public string $kind,
        public array $payload = [],
    ) {}

    public static function jobStatus(int $jobId, string $status): self
    {
        return new self('job_status', ['job_id' => $jobId, 'status' => $status]);
    }

    /**
     * @param  array<string, mixed>  $invoiceRow
     */
    public static function invoice(int $invoiceId, array $invoiceRow): self
    {
        $balance = (float) ($invoiceRow['balance'] ?? 0);
        $updatedAt = (string) ($invoiceRow['updated_at'] ?? '');

        return new self('invoice', [
            'invoice_id' => $invoiceId,
            'balance' => $balance,
            'updated_at' => $updatedAt,
            'token' => hash('sha256', $invoiceId.'|'.$balance.'|'.$updatedAt),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return ['kind' => $this->kind, 'payload' => $this->payload];
    }
}
