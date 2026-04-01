<?php

declare(strict_types=1);

namespace App\Services\Flow;

use App\Models\Employee;
use App\Services\InvoiceListService;
use App\Services\JobService;
use Illuminate\Http\Request;

/**
 * Read-only FlowChat command execution (orders / lists).
 */
final class QueryExecutor
{
    public function __construct(
        private readonly JobService $jobs,
        private readonly InvoiceListService $invoiceList,
    ) {}

    /**
     * @param  array{intent:string,entity:string,entity_id:int|null,payload:array<string,mixed>,confidence:float}  $intent
     * @return array{type:string,text:string,data:array<string,mixed>,actions:array<int,array<string,mixed>>}
     */
    public function execute(Employee $user, array $intent, Request $request): array
    {
        ExecutionSealAssertion::assertPayloadSealApproved($intent);

        return match ($intent['intent']) {
            'GET_ORDERS' => $this->getOrders($request),
            'GET_PENDING' => $this->getPending($request),
            'GET_INVOICES' => $this->getInvoices($request),
            default => [
                'type' => 'error',
                'text' => 'Unsupported command.',
                'data' => [],
                'actions' => [],
            ],
        };
    }

    /** @return array{type:string,text:string,data:array<string,mixed>,actions:array<int,array<string,mixed>>} */
    private function getOrders(Request $request): array
    {
        $payload = $this->jobs->employeeIndexPayload($request);
        $rows = collect($payload['jobs'] ?? [])->take(5)->values()->all();

        return [
            'type' => 'success',
            'text' => 'Here are your latest orders.',
            'data' => [
                'jobs' => $rows,
                'count' => (int) ($payload['total'] ?? count($rows)),
            ],
            'actions' => [
                [
                    'label' => 'Open jobs',
                    'href' => route('employee.jobs.index'),
                ],
            ],
        ];
    }

    /** @return array{type:string,text:string,data:array<string,mixed>,actions:array<int,array<string,mixed>>} */
    private function getInvoices(Request $request): array
    {
        $payload = $this->invoiceList->indexPayload($request);
        $inv = $payload['invoices'] ?? [];
        $rows = is_array($inv) && isset($inv['data']) && is_array($inv['data'])
            ? array_slice(array_values($inv['data']), 0, 5)
            : [];
        $total = is_array($inv) ? (int) ($inv['total'] ?? count($rows)) : count($rows);

        return [
            'type' => 'success',
            'text' => 'Here are recent invoices.',
            'data' => [
                'invoices' => $rows,
                'count' => $total,
            ],
            'actions' => [
                [
                    'label' => 'Open invoices',
                    'href' => route('invoices.index'),
                ],
            ],
        ];
    }

    /** @return array{type:string,text:string,data:array<string,mixed>,actions:array<int,array<string,mixed>>} */
    private function getPending(Request $request): array
    {
        $clone = Request::create($request->path(), 'GET', array_merge($request->query(), ['status' => 'Pending']));
        $clone->setUserResolver(fn () => $request->user());
        $payload = $this->jobs->employeeIndexPayload($clone);
        $rows = collect($payload['jobs'] ?? [])->take(5)->values()->all();

        return [
            'type' => 'success',
            'text' => 'Here are your pending orders.',
            'data' => [
                'jobs' => $rows,
                'count' => (int) ($payload['total'] ?? count($rows)),
            ],
            'actions' => [
                [
                    'label' => 'View pending',
                    'href' => route('employee.jobs.index', ['status' => 'Pending']),
                ],
            ],
        ];
    }
}
