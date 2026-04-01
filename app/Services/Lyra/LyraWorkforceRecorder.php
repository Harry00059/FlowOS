<?php

declare(strict_types=1);

namespace App\Services\Lyra;

use App\Models\Employee;

final class LyraWorkforceRecorder
{
    public function __construct(
        private readonly LyraEventStore $store,
    ) {}

    public function recordEmployeeLogin(Employee $employee): void
    {
        $this->store->insert(
            eventType: LyraEventType::LOGIN,
            flowTraceId: null,
            intent: '',
            entity: 'employee',
            entityId: (int) $employee->id,
            actorType: 'employee',
            actorId: (int) $employee->id,
            inputs: ['username' => (string) ($employee->username ?? '')],
            outputsFull: ['name' => (string) ($employee->name ?? '')],
            executionStatus: 'success',
            metadata: null,
            outputsSmall: ['action' => 'login', 'employee_id' => (int) $employee->id],
            sequenceNo: null,
            parentEventId: null,
            source: 'user',
            confidence: 'high',
        );
    }

    public function recordEmployeeLogout(int $employeeId): void
    {
        $this->store->insert(
            eventType: LyraEventType::LOGOUT,
            flowTraceId: null,
            intent: '',
            entity: 'employee',
            entityId: $employeeId,
            actorType: 'employee',
            actorId: $employeeId,
            inputs: [],
            outputsFull: [],
            executionStatus: 'success',
            metadata: null,
            outputsSmall: ['action' => 'logout', 'employee_id' => $employeeId],
            sequenceNo: null,
            parentEventId: null,
            source: 'user',
            confidence: 'high',
        );
    }

    /**
     * @param  array<string, mixed>  $extraInputs
     */
    public function recordJobStatusUpdated(
        int $employeeId,
        int $jobId,
        string $oldStatus,
        string $newStatus,
        array $extraInputs = [],
    ): void {
        $outputsSmall = [
            'job_id' => $jobId,
            'old_status' => $oldStatus,
            'new_status' => $newStatus,
        ];
        $this->store->insert(
            eventType: LyraEventType::JOB_STATUS_UPDATED,
            flowTraceId: null,
            intent: 'UPDATE_STATUS',
            entity: 'job',
            entityId: $jobId,
            actorType: 'employee',
            actorId: $employeeId,
            inputs: array_merge(['old_status' => $oldStatus, 'new_status' => $newStatus], $extraInputs),
            outputsFull: ['job_id' => $jobId, 'status' => $newStatus],
            executionStatus: 'success',
            metadata: null,
            outputsSmall: $outputsSmall,
            sequenceNo: null,
            parentEventId: null,
            source: 'user',
            confidence: 'high',
        );
    }

    /**
     * @param  array<string, mixed>  $extraInputs
     */
    public function recordJobStarted(
        int $employeeId,
        int $jobId,
        string $oldStatus,
        string $newStatus,
        array $extraInputs = [],
    ): void {
        $outputsSmall = [
            'job_id' => $jobId,
            'old_status' => $oldStatus,
            'new_status' => $newStatus,
            'milestone' => 'job_started',
        ];
        $this->store->insert(
            eventType: LyraEventType::JOB_STARTED,
            flowTraceId: null,
            intent: 'UPDATE_STATUS',
            entity: 'job',
            entityId: $jobId,
            actorType: 'employee',
            actorId: $employeeId,
            inputs: array_merge(['old_status' => $oldStatus, 'new_status' => $newStatus], $extraInputs),
            outputsFull: ['job_id' => $jobId, 'status' => $newStatus],
            executionStatus: 'success',
            metadata: null,
            outputsSmall: $outputsSmall,
            sequenceNo: null,
            parentEventId: null,
            source: 'user',
            confidence: 'high',
        );
    }

    /**
     * @param  array<string, mixed>|null  $metadata
     */
    public function recordIdleDetected(int $employeeId, ?array $metadata = null): void
    {
        $this->store->insert(
            eventType: LyraEventType::IDLE_DETECTED,
            flowTraceId: null,
            intent: '',
            entity: 'employee',
            entityId: $employeeId,
            actorType: 'system',
            actorId: null,
            inputs: [],
            outputsFull: [],
            executionStatus: 'success',
            metadata: array_merge(['employee_id' => $employeeId], $metadata ?? []),
            outputsSmall: ['employee_id' => $employeeId, 'reason' => 'idle_threshold'],
            sequenceNo: null,
            parentEventId: null,
            source: 'lyra',
            confidence: 'medium',
        );
    }
}
