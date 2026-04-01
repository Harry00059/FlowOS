<?php

declare(strict_types=1);

namespace App\Services\Kairon\Guards;

use App\Models\Employee;
use App\Services\FlowCrew\FlowCrewUiMutationRecorder;
use App\Services\InvoiceService;
use App\Services\Kairon\Commands\CreateInvoiceCommand;
use App\Services\Kairon\KaironDecision;
use App\Services\Kairon\KaironExecutionSeal;
use App\Services\Kairon\KaironGate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Financial wall: only mutating store methods are gated; read helpers delegate verbatim.
 */
final class KaironGuardedInvoiceService
{
    public function __construct(
        private readonly InvoiceService $inner,
        private readonly KaironGate $gate,
        private readonly KaironExecutionSeal $seal,
        private readonly FlowCrewUiMutationRecorder $uiMutationRecorder,
    ) {}

    public function __call(string $name, array $arguments): mixed
    {
        return $this->inner->{$name}(...$arguments);
    }

    public function normalCreatePagePayload(Request $request): array|RedirectResponse
    {
        return $this->inner->normalCreatePagePayload($request);
    }

    public function todayInvoicesPayload(Request $request): array
    {
        return $this->inner->todayInvoicesPayload($request);
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    public function normalStore(Request $request, array $validated): RedirectResponse
    {
        $actorId = (int) $request->user()->getAuthIdentifier();
        $cmd = CreateInvoiceCommand::normalStore($actorId);
        $decision = $this->gate->approve($cmd);
        if (! $decision->isApproved()) {
            return back()->withInput()->with('error', $this->flashFromDecision($decision));
        }

        $response = $this->seal->runAuthorized(fn (): RedirectResponse => $this->inner->normalStore($request, $validated));
        $user = $request->user();
        if ($user instanceof Employee) {
            $this->uiMutationRecorder->recordSuccessfulUiMutation(
                $user,
                $request,
                FlowCrewUiMutationRecorder::legacyIntentFromCreateInvoice($cmd),
                'Normal invoice created',
                ['channel' => $cmd->channel],
            );
        }

        return $response;
    }

    public function cpCreatePagePayload(Request $request): array|RedirectResponse
    {
        return $this->inner->cpCreatePagePayload($request);
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    public function cpStore(Request $request, array $validated): RedirectResponse
    {
        $actorId = (int) $request->user()->getAuthIdentifier();
        $cmd = CreateInvoiceCommand::cpStore($actorId);
        $decision = $this->gate->approve($cmd);
        if (! $decision->isApproved()) {
            return back()->withInput()->with('error', $this->flashFromDecision($decision));
        }

        $response = $this->seal->runAuthorized(fn (): RedirectResponse => $this->inner->cpStore($request, $validated));
        $user = $request->user();
        if ($user instanceof Employee) {
            $this->uiMutationRecorder->recordSuccessfulUiMutation(
                $user,
                $request,
                FlowCrewUiMutationRecorder::legacyIntentFromCreateInvoice($cmd),
                'CP invoice created',
                ['channel' => $cmd->channel],
            );
        }

        return $response;
    }

    private function flashFromDecision(KaironDecision $decision): string
    {
        if ($decision->reason !== '') {
            return $decision->reason;
        }

        return 'Invoice action blocked by Kairon.';
    }
}
