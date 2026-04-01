<?php

declare(strict_types=1);

namespace App\Services\Flow;

use App\Models\Employee;
use App\Services\EmployeeJobEditService;
use App\Services\Execution\JobExecutionAdapter;
use App\Services\Kairon\DefaultKaironGate;
use App\Services\Kairon\KaironExecutionSeal;
use App\Services\Lyra\LyraEventStore;
use App\Services\Lyra\LyraEventType;
use App\Services\Lyra\LyraWorkforceRecorder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Job lifecycle mutations from FlowChat (status, etc.).
 */
final class FlowOpsExecutor
{
    public function __construct(
        private readonly EmployeeJobEditService $jobEditor,
        private readonly JobExecutionAdapter $jobExecution,
        private readonly KaironExecutionSeal $kaironSeal,
        private readonly LyraWorkforceRecorder $lyraWorkforce,
        private readonly LyraEventStore $lyraEvents,
    ) {}

    /**
     * @param  array{intent:string,entity:string,entity_id:int|null,payload:array<string,mixed>,confidence:float}  $intent
     * @return array{type:string,text:string,data:array<string,mixed>,actions:array<int,array<string,mixed>>}
     */
    public function execute(Employee $user, array $intent, Request $request): array
    {
        ExecutionSealAssertion::assertPayloadSealApproved($intent);

        return match ($intent['intent']) {
            'UPDATE_STATUS' => $this->updateStatus($user, $intent),
            'CREATE_JOB' => $this->createJob($user, $intent, $request),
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

        $payload = $intent['payload'] ?? [];
        if (! is_array($payload) || ! array_key_exists('status', $payload)) {
            if ((bool) config('flowcrew.strict_mode', true)) {
                return [
                    'type' => 'error',
                    'text' => 'Missing status',
                    'data' => [],
                    'actions' => [],
                ];
            }
            if (! is_array($payload)) {
                $intent['payload'] = [];
                $payload = $intent['payload'];
            }
            $payload['status'] = 'Pending';
            $intent['payload'] = $payload;
        }

        $status = (string) ($intent['payload']['status'] ?? 'Pending');
        $oldStatus = (string) ($job->status ?? '');
        if (! $this->isAllowedStatusWorkflowTransition($oldStatus, $status)) {
            Log::warning('flowos.edge_case', [
                'case' => 'aegis_status_transition_blocked',
                'job_id' => $jobId,
                'from' => $oldStatus,
                'to' => $status,
            ]);

            return [
                'type' => 'blocked',
                'text' => 'Invalid status transition.',
                'data' => [
                    'aegis' => [
                        'status' => 'blocked',
                        'reason' => 'Invalid status transition',
                    ],
                    'job_id' => $jobId,
                    'from_status' => $oldStatus,
                    'to_status' => $status,
                ],
                'actions' => [],
            ];
        }

        $statusReq = Request::create('/internal/flowchat-status', 'POST', [
            'status' => $status,
            'checkout_confirmed' => $status === 'Completed',
        ]);
        $statusReq->setUserResolver(fn () => $user);

        $this->kaironSeal->assertAuthorizedExecution();

        $result = $this->jobExecution->updateStatus($statusReq, $job, $jobId, (int) $user->id);

        if (! ($result['ok'] ?? false)) {
            return [
                'type' => 'error',
                'text' => (string) ($result['message'] ?? 'Could not update status.'),
                'data' => [],
                'actions' => [],
            ];
        }

        $this->lyraWorkforce->recordJobStatusUpdated((int) $user->id, $jobId, $oldStatus, $status);
        if ($this->isJobStartedTransition($oldStatus, $status)) {
            $this->lyraWorkforce->recordJobStarted((int) $user->id, $jobId, $oldStatus, $status);
        }

        return [
            'type' => 'success',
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

    /**
     * Matches {@see DefaultKaironGate::isValidStatusTransition} (single-step progression on core workflow).
     */
    private function isAllowedStatusWorkflowTransition(string $from, string $to): bool
    {
        if ($from === $to) {
            return true;
        }

        $workflow = sst_job_status_workflow();
        $iFrom = array_search($from, $workflow, true);
        $iTo = array_search($to, $workflow, true);
        if ($iFrom === false || $iTo === false) {
            return true;
        }

        if ($iTo > $iFrom + 1) {
            return false;
        }

        return true;
    }

    private function isJobStartedTransition(string $oldStatus, string $newStatus): bool
    {
        $old = trim($oldStatus);
        $new = trim($newStatus);
        if ($new === '' || strcasecmp($old, $new) === 0) {
            return false;
        }

        return $old === '' || strcasecmp($old, 'Pending') === 0;
    }

    /**
     * @param  array{intent:string,entity:string,entity_id:int|null,payload:array<string,mixed>,confidence:float}  $intent
     * @return array{type:string,text:string,data:array<string,mixed>,actions:array<int,array<string,mixed>>}
     */
    private function createJob(Employee $user, array $intent, Request $request): array
    {
        $this->kaironSeal->assertAuthorizedExecution();
        $payload = is_array($intent['payload'] ?? null) ? $intent['payload'] : [];
        $jobType = trim((string) ($payload['job_type'] ?? ''));
        $customerId = (int) ($payload['customer_id'] ?? 0);
        $customerName = trim((string) ($payload['customer_name'] ?? ''));

        if ($jobType === '' || ($customerId <= 0 && $customerName === '')) {
            return [
                'type' => 'error',
                'text' => 'Missing required fields',
                'data' => [],
                'actions' => [],
            ];
        }

        if ($customerId <= 0) {
            if (! Schema::hasTable('customers')) {
                return [
                    'type' => 'error',
                    'text' => 'Missing required fields',
                    'data' => [],
                    'actions' => [],
                ];
            }
            try {
                $needle = mb_strtolower($customerName);
                $ids = DB::table('customers')
                    ->whereRaw('LOWER(TRIM(name)) = ?', [$needle])
                    ->pluck('id');
            } catch (\Throwable) {
                return [
                    'type' => 'error',
                    'text' => 'Could not look up customer.',
                    'data' => [],
                    'actions' => [],
                ];
            }
            if ($ids->count() !== 1) {
                return [
                    'type' => 'error',
                    'text' => 'Customer name must match exactly one customer.',
                    'data' => [],
                    'actions' => [],
                ];
            }
            $customerId = (int) $ids->first();
        }

        $customerRow = null;
        try {
            $customerRow = DB::table('customers')->where('id', $customerId)->first();
        } catch (\Throwable) {
            return [
                'type' => 'error',
                'text' => 'Could not validate customer.',
                'data' => [],
                'actions' => [],
            ];
        }
        if ($customerRow === null) {
            return [
                'type' => 'error',
                'text' => 'Customer not found.',
                'data' => [],
                'actions' => [],
            ];
        }

        $rowMobile = trim((string) ($customerRow->mobile ?? ''));
        if ($rowMobile === '') {
            return [
                'type' => 'error',
                'text' => 'Missing required fields',
                'data' => [],
                'actions' => [],
            ];
        }

        $payloadMobileDigits = preg_replace('/\D+/', '', (string) ($payload['mobile'] ?? '')) ?? '';
        if (strlen($payloadMobileDigits) >= 10) {
            $payloadMobileDigits = substr($payloadMobileDigits, -10);
            $rowDigitsNorm = preg_replace('/\D+/', '', $rowMobile) ?? '';
            $rowDigits = strlen($rowDigitsNorm) >= 10 ? substr($rowDigitsNorm, -10) : $rowDigitsNorm;
            if ($rowDigits !== $payloadMobileDigits) {
                return [
                    'type' => 'error',
                    'text' => 'Missing required fields',
                    'data' => [],
                    'actions' => [],
                ];
            }
        }

        $divisionId = (int) ($user->division_id ?? 0);
        if ($divisionId <= 0 && Schema::hasTable('divisions')) {
            try {
                $divisionId = (int) (DB::table('divisions')->orderBy('id')->value('id') ?? 0);
            } catch (\Throwable) {
                $divisionId = 0;
            }
        }
        if ($divisionId <= 0) {
            return [
                'type' => 'error',
                'text' => 'No division available for job creation.',
                'data' => [],
                'actions' => [],
            ];
        }

        $description = $this->buildJobDescriptionFromPayload($payload);

        $validated = [
            'customer_id' => $customerId,
            'division_id' => $divisionId,
            'assigned_to' => null,
            'service_type' => $jobType,
            'description' => $description,
            'priority' => 'normal',
            'payment_mode' => 'pending',
            'purchase_cost' => 0.0,
            'total_amount' => 0.0,
            'advance_paid' => 0.0,
        ];

        try {
            $created = $this->jobExecution->create($request, (int) $user->id, $validated);
        } catch (\Throwable $e) {
            Log::warning('flowos.edge_case', [
                'case' => 'job_creation_failed',
                'reason' => 'exception',
                'error' => $e->getMessage(),
            ]);

            return [
                'type' => 'error',
                'text' => 'Job creation failed',
                'data' => ['job_id' => null],
                'actions' => [],
            ];
        }

        $jobId = (int) ($created['id'] ?? 0);
        if ($jobId <= 0) {
            Log::warning('job_creation_failed', [
                'customer_id' => $customerId,
                'employee_id' => $user->id,
                'created' => $created,
            ]);
            Log::warning('flowos.edge_case', [
                'case' => 'job_creation_failed',
                'reason' => 'missing_job_id',
            ]);
            Log::warning('flowos.execution_issue', [
                'context' => 'FlowOpsExecutor::createJob',
                'error' => 'Job ID missing after createJob service returned.',
            ]);

            return [
                'type' => 'error',
                'text' => 'Job creation failed',
                'data' => ['job_id' => null],
                'actions' => [],
            ];
        }

        $this->lyraEvents->insert(
            LyraEventType::JOB_CREATED,
            null,
            'CREATE_JOB',
            'job',
            $jobId,
            'employee',
            (int) $user->id,
            ['customer_id' => $customerId, 'job_type' => $jobType],
            $created,
            'success',
            null,
            ['job_id' => $jobId],
            null,
            null,
            'user',
            'high',
        );

        return [
            'type' => 'success',
            'text' => sprintf('Job #%d created (%s).', $jobId, $created['short_code'] ?? ''),
            'data' => [
                'job_id' => $jobId,
                'customer_id' => $customerId,
                'service_type' => $jobType,
            ],
            'actions' => [
                ['label' => 'Open job', 'href' => route('employee.jobs.show', $jobId)],
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function buildJobDescriptionFromPayload(array $payload): string
    {
        $lines = [];
        $jt = trim((string) ($payload['job_type'] ?? ''));
        if ($jt !== '') {
            $lines[] = $jt;
        }
        $ed = trim((string) ($payload['event_date'] ?? ''));
        if ($ed !== '') {
            $lines[] = 'Event: '.$ed;
        }

        return implode(' — ', $lines);
    }
}
