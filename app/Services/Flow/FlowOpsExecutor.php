<?php

declare(strict_types=1);

namespace App\Services\Flow;

use App\Models\Employee;
use App\Services\EmployeeJobEditService;
use App\Services\Kairon\KaironExecutionSeal;
use Illuminate\Http\Request;

/**
 * Job lifecycle mutations from FlowChat (status, etc.).
 */
final class FlowOpsExecutor
{
    public function __construct(
        private readonly EmployeeJobEditService $jobEditor,
        private readonly KaironExecutionSeal $kaironSeal,
    ) {}

    /**
     * @param  array{intent:string,entity:string,entity_id:int|null,payload:array<string,mixed>,confidence:float}  $intent
     * @return array{type:string,text:string,data:array<string,mixed>,actions:array<int,array<string,mixed>>}
     */
    public function execute(Employee $user, array $intent, Request $request): array
    {
        return match ($intent['intent']) {
            'UPDATE_STATUS' => $this->updateStatus($user, $intent),
            default => [
                'type' => 'error',
                'text' => 'Unsupported command.',
                'data' => [],
                'actions' => [],
            ],
        };
    }

    /** @param array{intent:string,entity:string,entity_id:int|null,payload:array<string,mixed>,confidence:float} $intent */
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

        $this->kaironSeal->assertAuthorizedExecution();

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
