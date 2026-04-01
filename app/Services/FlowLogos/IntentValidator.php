<?php

declare(strict_types=1);

namespace App\Services\FlowLogos;

use App\Models\Employee;
use App\Services\EmployeeJobEditService;

final class IntentValidator
{
    public function __construct(
        private readonly EmployeeJobEditService $jobEditor,
    ) {}

    /**
     * @param  array{intent:string,entity:string,entity_id:int|null,payload:array<string,mixed>,confidence:float}  $intent
     * @return array{ok:bool,error?:string}
     */
    public function validate(Employee $user, array $intent): array
    {
        if (($intent['intent'] ?? '') === 'UNKNOWN') {
            return ['ok' => false, 'error' => 'Could not understand command.'];
        }

        if (! in_array($intent['intent'], ['GET_ORDERS', 'GET_PENDING', 'GET_INVOICES', 'UPDATE_STATUS', 'PAYMENT_UPDATE', 'FLOW_DOMAIN_ACTION', 'CREATE_CUSTOMER', 'CREATE_JOB'], true)) {
            return ['ok' => false, 'error' => 'Unsupported command.'];
        }

        $entity = (string) ($intent['entity'] ?? '');
        $allowedEntities = ['order', 'customer', 'job', 'invoice'];
        if (! in_array($entity, $allowedEntities, true)) {
            return ['ok' => false, 'error' => 'Unsupported entity.'];
        }

        if ($intent['intent'] === 'UPDATE_STATUS') {
            $jobId = (int) ($intent['entity_id'] ?? 0);
            if ($jobId <= 0) {
                return ['ok' => false, 'error' => 'Please include a job number.'];
            }

            $status = (string) ($intent['payload']['status'] ?? '');
            if (! in_array($status, sst_job_allowed_statuses(), true)) {
                return ['ok' => false, 'error' => 'Status is not allowed.'];
            }

            $job = $this->jobEditor->loadEditableJob($jobId, (int) $user->id);
            if ($job === null) {
                return ['ok' => true];
            }
        }

        if ($intent['intent'] === 'PAYMENT_UPDATE') {
            $jobId = (int) ($intent['entity_id'] ?? 0);
            if ($jobId <= 0) {
                return ['ok' => false, 'error' => 'Job context is required for payment notes.'];
            }

            $job = $this->jobEditor->loadEditableJob($jobId, (int) $user->id);
            if ($job === null) {
                return ['ok' => false, 'error' => 'Job not found or access denied.'];
            }
        }

        if ($intent['intent'] === 'FLOW_DOMAIN_ACTION') {
            $jobId = (int) ($intent['entity_id'] ?? 0);
            if ($jobId > 0) {
                $job = $this->jobEditor->loadEditableJob($jobId, (int) $user->id);
                if ($job === null) {
                    return ['ok' => false, 'error' => 'Job not found or access denied.'];
                }
            }
        }

        return ['ok' => true];
    }
}
