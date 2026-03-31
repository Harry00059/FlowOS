<?php

declare(strict_types=1);

namespace App\Services\Flow;

use App\Models\Employee;
use App\Services\JobService;
use Illuminate\Http\Request;

/**
 * Read-only FlowChat command execution (orders / lists).
 */
final class QueryExecutor
{
    public function __construct(
        private readonly JobService $jobs,
    ) {}

    /**
     * @param  array{intent:string,entity:string,entity_id:int|null,payload:array<string,mixed>,confidence:float}  $intent
     * @return array{type:string,text:string,data:array<string,mixed>,actions:array<int,array<string,mixed>>}
     */
    public function execute(Employee $user, array $intent, Request $request): array
    {
        return match ($intent['intent']) {
            'GET_ORDERS' => $this->getOrders($request),
            'GET_PENDING' => $this->getPending($request),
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
            'type' => 'message',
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
    private function getPending(Request $request): array
    {
        $clone = Request::create($request->path(), 'GET', array_merge($request->query(), ['status' => 'Pending']));
        $clone->setUserResolver(fn () => $request->user());
        $payload = $this->jobs->employeeIndexPayload($clone);
        $rows = collect($payload['jobs'] ?? [])->take(5)->values()->all();

        return [
            'type' => 'message',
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
