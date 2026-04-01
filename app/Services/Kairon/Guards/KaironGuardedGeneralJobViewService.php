<?php

declare(strict_types=1);

namespace App\Services\Kairon\Guards;

use App\Models\Employee;
use App\Services\FlowCrew\FlowCrewUiMutationRecorder;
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
        private readonly FlowCrewUiMutationRecorder $uiMutationRecorder,
    ) {}

    public function __call(string $name, array $arguments): mixed
    {
        return $this->inner->{$name}(...$arguments);
    }

    public function quickNote(Request $request, int $jobId, int $empId): ?string
    {
        return $this->runGated($request, 'quick_note', $jobId, $empId, null, fn (): ?string => $this->inner->quickNote($request, $jobId, $empId));
    }

    public function addTimelineUpdate(Request $request, object $job, int $jobId, int $empId): ?string
    {
        return $this->runGated($request, 'add_timeline', $jobId, $empId, null, fn (): ?string => $this->inner->addTimelineUpdate($request, $job, $jobId, $empId));
    }

    public function assignTechnician(Request $request, object $job, int $jobId, int $empId): ?string
    {
        return $this->runGated($request, 'assign_technician', $jobId, $empId, null, fn (): ?string => $this->inner->assignTechnician($request, $job, $jobId, $empId));
    }

    public function saveJobSheetMeta(Request $request, int $jobId): ?string
    {
        return $this->runGated($request, 'save_meta', $jobId, (int) ($request->user()->id ?? 0), null, fn (): ?string => $this->inner->saveJobSheetMeta($request, $jobId));
    }

    public function checklistToggle(Request $request, int $jobId, int $empId): ?string
    {
        return $this->runGated($request, 'checklist_toggle', $jobId, $empId, null, fn (): ?string => $this->inner->checklistToggle($request, $jobId, $empId));
    }

    public function initQcChecklist(int $jobId, int $empId): ?string
    {
        $request = request();
        if (! $request instanceof Request) {
            $decision = $this->gate->approve(TransitionJobCommand::generalJobView('init_qc', $jobId, $empId, null));
            if (! $decision->isApproved()) {
                return $decision->reason !== '' ? $decision->reason : 'Blocked by Kairon.';
            }

            return $this->seal->runAuthorized(fn (): ?string => $this->inner->initQcChecklist($jobId, $empId));
        }

        return $this->runGated($request, 'init_qc', $jobId, $empId, null, fn (): ?string => $this->inner->initQcChecklist($jobId, $empId));
    }

    public function intakeSkip(Request $request, int $jobId, int $empId): ?string
    {
        return $this->runGated($request, 'intake_skip', $jobId, $empId, null, fn (): ?string => $this->inner->intakeSkip($request, $jobId, $empId));
    }

    public function credentialSave(Request $request, int $jobId): ?string
    {
        return $this->runGated($request, 'credential_save', $jobId, (int) ($request->user()->id ?? 0), null, fn (): ?string => $this->inner->credentialSave($request, $jobId));
    }

    public function intakeUpload(Request $request, object $job, int $jobId, int $employeeId): ?string
    {
        return $this->runGated($request, 'intake_upload', $jobId, $employeeId, null, fn (): ?string => $this->inner->intakeUpload($request, $job, $jobId, $employeeId));
    }

    public function recordPayment(Request $request, int $jobId, Employee $user): ?string
    {
        return $this->runGated($request, 'record_payment_job', $jobId, (int) $user->id, null, fn (): ?string => $this->inner->recordPayment($request, $jobId, $user));
    }

    /**
     * @template T
     *
     * @param  callable(): ?string  $callback
     */
    private function runGated(Request $request, string $operation, int $jobId, int $actorId, ?string $toStatus, callable $callback): ?string
    {
        $cmd = TransitionJobCommand::generalJobView($operation, $jobId, $actorId, $toStatus);
        $decision = $this->gate->approve($cmd);
        if (! $decision->isApproved()) {
            return $decision->reason !== '' ? $decision->reason : 'Blocked by Kairon.';
        }

        $result = $this->seal->runAuthorized($callback);

        $user = $request->user();
        if ($result === null && $user instanceof Employee) {
            $this->uiMutationRecorder->recordSuccessfulUiMutation(
                $user,
                $request,
                FlowCrewUiMutationRecorder::legacyIntentFromTransitionJob($cmd),
                'General job view updated',
                ['general_operation' => $operation],
            );
        }

        return $result;
    }
}
