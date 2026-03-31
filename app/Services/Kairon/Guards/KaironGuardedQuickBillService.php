<?php

declare(strict_types=1);

namespace App\Services\Kairon\Guards;

use App\Services\Kairon\Commands\CreateInvoiceCommand;
use App\Services\Kairon\KaironDecision;
use App\Services\Kairon\KaironExecutionSeal;
use App\Services\Kairon\KaironGate;
use App\Services\QuickBillService;
use Illuminate\Http\Request;

final class KaironGuardedQuickBillService
{
    public function __construct(
        private readonly QuickBillService $inner,
        private readonly KaironGate $gate,
        private readonly KaironExecutionSeal $seal,
    ) {}

    /**
     * @return array{invoice_id: int, invoice_number: string, needs_approval: bool}
     */
    public function save(Request $request, int $empId): array
    {
        $decision = $this->gate->approve(CreateInvoiceCommand::quickBill($empId));
        if (! $decision->isApproved()) {
            throw new \InvalidArgumentException(
                $decision->reason !== '' ? $decision->reason : 'Quick bill blocked by Kairon.'
            );
        }

        return $this->seal->runAuthorized(fn (): array => $this->inner->save($request, $empId));
    }
}
