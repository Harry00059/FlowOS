<?php

declare(strict_types=1);

namespace App\Services\Kairon\Guards;

use App\Models\Employee;
use App\Services\FlowCrew\FlowCrewUiMutationRecorder;
use App\Services\Kairon\Commands\CreateInvoiceCommand;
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
        private readonly FlowCrewUiMutationRecorder $uiMutationRecorder,
    ) {}

    /**
     * @return array{invoice_id: int, invoice_number: string, needs_approval: bool}
     */
    public function save(Request $request, int $empId): array
    {
        $cmd = CreateInvoiceCommand::quickBill($empId);
        $decision = $this->gate->approve($cmd);
        if (! $decision->isApproved()) {
            throw new \InvalidArgumentException(
                $decision->reason !== '' ? $decision->reason : 'Quick bill blocked by Kairon.'
            );
        }

        $result = $this->seal->runAuthorized(fn (): array => $this->inner->save($request, $empId));

        $user = $request->user();
        if ($user instanceof Employee) {
            $legacy = FlowCrewUiMutationRecorder::legacyIntentFromCreateInvoice($cmd);
            $invoiceId = (int) ($result['invoice_id'] ?? 0);
            if ($invoiceId > 0) {
                $legacy['entity_id'] = $invoiceId;
            }
            $this->uiMutationRecorder->recordSuccessfulUiMutation(
                $user,
                $request,
                $legacy,
                'Quick bill saved',
                ['invoice_id' => $invoiceId, 'channel' => $cmd->channel],
            );
        }

        return $result;
    }
}
