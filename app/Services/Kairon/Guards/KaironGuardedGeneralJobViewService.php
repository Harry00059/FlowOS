<?php

declare(strict_types=1);

namespace App\Services\Kairon\Guards;

use App\Models\Employee;
use App\Services\GeneralJobViewService;
use App\Services\Kairon\Commands\TransitionJobCommand;
use App\Services\Kairon\KaironExecutionSeal;
use App\Services\Kairon\KaironGate;
use Illuminate\Http\Request;

final class KaironGuardedGeneralJobViewService
{
    public function __construct(
        private readonly GeneralJobViewService $inner,
        private readonly KaironGate $gate,
        private readonly KaironExecutionSeal $seal,
    ) {}

    public function __call(string $name, array $arguments): mixed
    {
        return $this->inner->{$name}(...$arguments);
    }

    public function quickNote(Request $request, int $jobId, int $empId): ?string
    {
        return $this->runGated('quick_note', $jobId, $empId, null, fn (): ?string => $this->inner->quickNote($request, $jobId, $empId));
    }

    public function addTimelineUpdate(Request $request, object $job, int $jobId, int $empId): ?string
    {
        return $this->runGated('add_timeline', $jobId, $empId, null, fn (): ?string => $this->inner->addTimelineUpdate($request, $job, $jobId, $empId));
    }

    public function assignTechnician(Request $request, object $job, int $jobId, int $empId): ?string
    {
        return $this->runGated('assign_technician', $jobId, $empId, null, fn (): ?string => $this->inner->assignTechnician($request, $job, $jobId, $empId));
    }

    public function saveJobSheetMeta(Request $request, int $jobId): ?string
    {
        return $this->runGated('save_meta', $jobId, (int) ($request->user()->id ?? 0), null, fn (): ?string => $this->inner->saveJobSheetMeta($request, $jobId));
    }

    public function checklistToggle(Request $request, int $jobId, int $empId): ?string
    {
        return $this->runGated('checklist_toggle', $jobId, $empId, null, fn (): ?string => $this->inner->checklistToggle($request, $jobId, $empId));
    }

    public function initQcChecklist(int $jobId, int $empId): ?string
    {
        return $this->runGated('init_qc', $jobId, $empId, null, fn (): ?string => $this->inner->initQcChecklist($jobId, $empId));
    }

    public function intakeSkip(Request $request, int $jobId, int $empId): ?string
    {
        return $this->runGated('intake_skip', $jobId, $empId, null, fn (): ?string => $this->inner->intakeSkip($request, $jobId, $empId));
    }

    public function credentialSave(Request $request, int $jobId): ?string
    {
        return $this->runGated('credential_save', $jobId, (int) ($request->user()->id ?? 0), null, fn (): ?string => $this->inner->credentialSave($request, $jobId));
    }

    public function intakeUpload(Request $request, object $job, int $jobId, int $employeeId): ?string
    {
        return $this->runGated('intake_upload', $jobId, $employeeId, null, fn (): ?string => $this->inner->intakeUpload($request, $job, $jobId, $employeeId));
    }

    public function recordPayment(Request $request, int $jobId, Employee $user): ?string
    {
        return $this->runGated('record_payment_job', $jobId, (int) $user->id, null, fn (): ?string => $this->inner->recordPayment($request, $jobId, $user));
    }

    /**
     * @template T
     * @param  callable(): ?string  $callback
     */
    private function runGated(string $operation, int $jobId, int $actorId, ?string $toStatus, callable $callback): ?string
    {
        $decision = $this->gate->approve(TransitionJobCommand::generalJobView($operation, $jobId, $actorId, $toStatus));
        if (! $decision->isApproved()) {
            return $decision->reason !== '' ? $decision->reason : 'Blocked by Kairon.';
        }

        return $this->seal->runAuthorized($callback);
    }
}
