<?php

declare(strict_types=1);

namespace App\Services\Kairon\Commands;

final readonly class CreateInvoiceCommand implements KaironCommand
{
    public function __construct(
        public int $actorEmployeeId,
        public string $channel,
        public ?int $jobId = null,
    ) {}

    public static function normalStore(int $actorEmployeeId): self
    {
        return new self($actorEmployeeId, 'normal_invoice_store');
    }

    public static function cpStore(int $actorEmployeeId): self
    {
        return new self($actorEmployeeId, 'cp_invoice_store');
    }

    public static function quickBill(int $actorEmployeeId): self
    {
        return new self($actorEmployeeId, 'quick_bill');
    }
}
