<?php

declare(strict_types=1);

namespace App\Services\Kairon\Guards;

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
        $decision = $this->gate->approve(CreateInvoiceCommand::normalStore($actorId));
        if (! $decision->isApproved()) {
            return back()->withInput()->with('error', $this->flashFromDecision($decision));
        }

        return $this->seal->runAuthorized(fn (): RedirectResponse => $this->inner->normalStore($request, $validated));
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
        $decision = $this->gate->approve(CreateInvoiceCommand::cpStore($actorId));
        if (! $decision->isApproved()) {
            return back()->withInput()->with('error', $this->flashFromDecision($decision));
        }

        return $this->seal->runAuthorized(fn (): RedirectResponse => $this->inner->cpStore($request, $validated));
    }

    private function flashFromDecision(KaironDecision $decision): string
    {
        if ($decision->reason !== '') {
            return $decision->reason;
        }

        return 'Invoice action blocked by Kairon.';
    }
}
