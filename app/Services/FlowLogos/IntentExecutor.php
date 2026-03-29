<?php

declare(strict_types=1);

namespace App\Services\FlowLogos;

use App\Models\Employee;
use App\Services\EmployeeJobEditService;
use App\Services\JobService;
use Illuminate\Http\Request;

final class IntentExecutor
{
    public function __construct(
        private readonly JobService $jobs,
        private readonly EmployeeJobEditService $jobEditor,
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
            'UPDATE_STATUS' => $this->updateStatus($user, $intent),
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

    /** @param array{intent:string,entity:string,entity_id:int|null,payload:array<string,mixed>,confidence:float} $intent
     *  @return array{type:string,text:string,data:array<string,mixed>,actions:array<int,array<string,mixed>>}
     */
    private function updateStatus(Employee $user, array $intent): array
    {
        $jobId = (int) ($intent['entity_id'] ?? 0);
        $job = $this->jobEditor->loadEditableJob($jobId, (int) $user->id);
        if ($job === null) {
            return [
                'type' => 'error',
                'text' => 'Job not found or access denied.',
                'data' => [],
                'actions' => [],
            ];
        }

        $status = (string) ($intent['payload']['status'] ?? 'Pending');
        $statusReq = Request::create('/internal/flowchat-status', 'POST', [
            'status' => $status,
            'checkout_confirmed' => $status === 'Completed',
        ]);
        $statusReq->setUserResolver(fn () => $user);

        $result = $this->jobEditor->updateStatus($statusReq, $job, $jobId, (int) $user->id);

        if (! ($result['ok'] ?? false)) {
            return [
                'type' => 'error',
                'text' => (string) ($result['message'] ?? 'Could not update status.'),
                'data' => [],
                'actions' => [],
            ];
        }

        return [
            'type' => 'message',
            'text' => sprintf('Order #%d marked as %s.', $jobId, $status),
            'data' => [
                'job_id' => $jobId,
                'status' => $status,
            ],
            'actions' => [
                [
                    'label' => 'Open job',
                    'href' => route('employee.jobs.show', $jobId),
                ],
            ],
        ];
    }
}
