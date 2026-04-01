<?php

declare(strict_types=1);

namespace App\Services\Kairon\Guards;

use App\Helpers\ApiResponse;
use App\Models\Employee;
use App\Services\FlowCrew\FlowCrewUiMutationRecorder;
use App\Services\InvoicePaymentService;
use App\Services\Kairon\Commands\RecordPaymentCommand;
use App\Services\Kairon\KaironCommandContext;
use App\Services\Kairon\KaironDecision;
use App\Services\Kairon\KaironDriftSnapshot;
use App\Services\Kairon\KaironExecutionSeal;
use App\Services\Kairon\KaironGate;
use App\Services\Kairon\KaironIdempotencyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * THE WALL for invoice payment JSON actions (wraps {@see InvoicePaymentService}).
 */
final class KaironGuardedInvoicePaymentService
{
    public function __construct(
        private readonly InvoicePaymentService $inner,
        private readonly KaironGate $gate,
        private readonly KaironExecutionSeal $seal,
        private readonly KaironIdempotencyService $idempotency,
        private readonly FlowCrewUiMutationRecorder $uiMutationRecorder,
    ) {}

    /**
     * @param  array<string, mixed>  $validated
     */
    public function __invoke(Request $request, array $validated): JsonResponse
    {
        $actorId = (int) $request->user()->getAuthIdentifier();
        $idemKey = $this->resolveIdempotencyKey($actorId, $validated);

        $begin = $this->idempotency->begin($idemKey);
        if ($begin === 'duplicate_block') {
            return ApiResponse::error('Duplicate payment request (already completed).', 409);
        }
        if ($begin === 'inflight_block') {
            return ApiResponse::error('Payment request already in progress.', 409);
        }

        $role = '';
        $u = $request->user();
        if (is_object($u) && isset($u->role)) {
            $role = (string) $u->role;
        }

        $snapshot = $this->buildInvoiceSnapshot((int) ($validated['invoice_id'] ?? 0));
        $ctx = KaironCommandContext::ui($actorId, $role !== '' ? $role : 'employee');

        $cmd = new RecordPaymentCommand(
            $actorId,
            'record_payment',
            $validated,
            $snapshot,
            $ctx,
        );

        $decision = $this->gate->approve($cmd);

        if (! $decision->isApproved()) {
            $this->idempotency->releasePendingToFailed($idemKey);
            if ($decision->status === KaironDecision::STATUS_REQUIRES_CONFIRMATION) {
                return ApiResponse::error($decision->reason, 422);
            }

            return ApiResponse::error($decision->reason !== '' ? $decision->reason : 'Blocked by Kairon.', 403);
        }

        try {
            $this->gate->assertNoDrift($cmd);
        } catch (\Throwable $e) {
            $this->idempotency->releasePendingToFailed($idemKey);
            throw $e;
        }

        return $this->seal->runAuthorized(function () use ($request, $validated, $idemKey, $cmd): JsonResponse {
            try {
                $response = ($this->inner)($request, $validated);
                $this->idempotency->markCompleted($idemKey);
                $user = $request->user();
                if ($user instanceof Employee && $response->getStatusCode() < 400) {
                    $this->uiMutationRecorder->recordSuccessfulUiMutation(
                        $user,
                        $request,
                        FlowCrewUiMutationRecorder::legacyIntentFromRecordPayment($cmd),
                        'Invoice payment recorded',
                        [],
                    );
                }

                return $response;
            } catch (\Throwable $e) {
                $this->idempotency->markFailed($idemKey);
                throw $e;
            }
        });
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function resolveIdempotencyKey(int $actorId, array $validated): string
    {
        $raw = trim((string) ($validated['idempotency_key'] ?? ''));
        if ($raw !== '') {
            return hash('sha256', 'idem:'.substr($raw, 0, 500));
        }

        $invoiceId = (int) ($validated['invoice_id'] ?? 0);
        $amount = isset($validated['amount']) ? (string) $validated['amount'] : '';
        $action = trim((string) ($validated['action'] ?? ''));

        return hash('sha256', sprintf('pay:%d:%d:%s:%s', $actorId, $invoiceId, $amount, $action));
    }

    private function buildInvoiceSnapshot(int $invoiceId): ?KaironDriftSnapshot
    {
        if ($invoiceId <= 0 || ! Schema::hasTable('invoices')) {
            return null;
        }

        $row = DB::table('invoices')->where('id', $invoiceId)->first();
        if ($row === null) {
            return null;
        }

        return KaironDriftSnapshot::invoice($invoiceId, (array) $row);
    }
}
