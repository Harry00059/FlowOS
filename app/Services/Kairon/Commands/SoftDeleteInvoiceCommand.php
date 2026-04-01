<?php

declare(strict_types=1);

namespace App\Services\Kairon\Commands;

use App\Services\Kairon\DefaultKaironGate;

/**
 * Employee invoice soft-delete (is_deleted); policy evaluated in {@see DefaultKaironGate}.
 */
final readonly class SoftDeleteInvoiceCommand implements KaironCommand
{
    public function __construct(
        public int $actorEmployeeId,
        public int $invoiceId,
    ) {}
}
