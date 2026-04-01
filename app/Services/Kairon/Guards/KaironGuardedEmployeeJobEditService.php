<?php

declare(strict_types=1);

namespace App\Services\Kairon\Guards;

use App\Models\Employee;
use App\Services\EmployeeJobEditService;
use App\Services\FlowCrew\FlowCrewUiMutationRecorder;
use App\Services\Kairon\Commands\TransitionJobCommand;
use App\Services\Kairon\KaironCommandContext;
use App\Services\Kairon\KaironDecision;
use App\Services\Kairon\KaironDriftSnapshot;
use App\Services\Kairon\KaironExecutionSeal;
use App\Services\Kairon\KaironGate;
use Illuminate\Http\Request;

final class KaironGuardedEmployeeJobEditService
{
    public function __construct(
        private readonly EmployeeJobEditService $inner,
        private readonly KaironGate $gate,
        private readonly KaironExecutionSeal $seal,
        private readonly FlowCrewUiMutationRecorder $uiMutationRecorder,
    ) {}

    public function loadEditableJob(int $jobId, int $employeeId): ?object
    {
        return $this->inner->loadEditableJob($jobId, $employeeId);
    }

    public function jobExistsAndUserCanAccessNotes(int $jobId, Employee $user): ?object
    {
        return $this->inner->jobExistsAndUserCanAccessNotes($jobId, $user);
    }

    public function loadTimeline(int $jobId): array
    {
        return $this->inner->loadTimeline($jobId);
    }

    public function loadJobFiles(int $jobId): array
    {
        return $this->inner->loadJobFiles($jobId);
    }

    public function loadSmartNotes(int $jobId): array
    {
        return $this->inner->loadSmartNotes($jobId);
    }

    public function updateStatus(Request $request, object $job, int $jobId, int $employeeId): array
    {
        $to = (string) $request->input('status', '');
        $snap = KaironDriftSnapshot::jobStatus($jobId, (string) ($job->status ?? ''));
        $ctx = KaironCommandContext::ui($employeeId, 'employee');

        $cmd = TransitionJobCommand::employeeSheet('update_status', $jobId, $employeeId, $to !== '' ? $to : null, $snap, $ctx);
        $decision = $this->gate->approve($cmd);
        if (! $decision->isApproved()) {
            return ['ok' => false, 'message' => $this->messageFromDecision($decision), 'type' => 'error'];
        }

        $result = $this->seal->runAuthorized(function () use ($request, $job, $jobId, $employeeId, $cmd): array {
            $this->gate->assertNoDrift($cmd);

            return $this->inner->updateStatus($request, $job, $jobId, $employeeId);
        });

        $user = $request->user();
        if (($result['ok'] ?? false) && $user instanceof Employee) {
            $this->uiMutationRecorder->recordSuccessfulUiMutation(
                $user,
                $request,
                FlowCrewUiMutationRecorder::legacyIntentFromTransitionJob($cmd),
                'Job status updated',
                ['to_status' => $to],
            );
        }

        return $result;
    }

    public function editJobDetails(Request $request, object $job, int $jobId, int $employeeId): array
    {
        $cmd = TransitionJobCommand::employeeSheet('edit_job_details', $jobId, $employeeId);
        $decision = $this->gate->approve($cmd);
        if (! $decision->isApproved()) {
            return ['ok' => false, 'message' => $this->messageFromDecision($decision), 'type' => 'error'];
        }

        $result = $this->seal->runAuthorized(
            fn (): array => $this->inner->editJobDetails($request, $job, $jobId, $employeeId)
        );

        $user = $request->user();
        if (($result['ok'] ?? false) && $user instanceof Employee) {
            $this->uiMutationRecorder->recordSuccessfulUiMutation(
                $user,
                $request,
                FlowCrewUiMutationRecorder::legacyIntentFromTransitionJob($cmd),
                'Job details saved',
                [],
            );
        }

        return $result;
    }

    public function addTimelineNote(Request $request, int $jobId, int $employeeId): array
    {
        $cmd = TransitionJobCommand::employeeSheet('add_timeline_note', $jobId, $employeeId);
        $decision = $this->gate->approve($cmd);
        if (! $decision->isApproved()) {
            return ['ok' => false, 'message' => $this->messageFromDecision($decision), 'type' => 'error'];
        }

        $result = $this->seal->runAuthorized(
            fn (): array => $this->inner->addTimelineNote($request, $jobId, $employeeId)
        );

        $user = $request->user();
        if (($result['ok'] ?? false) && $user instanceof Employee) {
            $this->uiMutationRecorder->recordSuccessfulUiMutation(
                $user,
                $request,
                FlowCrewUiMutationRecorder::legacyIntentFromTransitionJob($cmd),
                'Timeline note added',
                [],
            );
        }

        return $result;
    }

    public function intakeUpload(Request $request, object $job, int $jobId, int $employeeId): array
    {
        $cmd = TransitionJobCommand::employeeSheet('intake_upload', $jobId, $employeeId);
        $decision = $this->gate->approve($cmd);
        if (! $decision->isApproved()) {
            return ['ok' => false, 'message' => $this->messageFromDecision($decision), 'type' => 'error'];
        }

        $result = $this->seal->runAuthorized(
            fn (): array => $this->inner->intakeUpload($request, $job, $jobId, $employeeId)
        );

        $user = $request->user();
        if (($result['ok'] ?? false) && $user instanceof Employee) {
            $this->uiMutationRecorder->recordSuccessfulUiMutation(
                $user,
                $request,
                FlowCrewUiMutationRecorder::legacyIntentFromTransitionJob($cmd),
                'Intake upload saved',
                [],
            );
        }

        return $result;
    }

    public function uploadPhoto(Request $request, int $jobId, int $employeeId): array
    {
        $cmd = TransitionJobCommand::employeeSheet('upload_photo', $jobId, $employeeId);
        $decision = $this->gate->approve($cmd);
        if (! $decision->isApproved()) {
            return ['ok' => false, 'message' => $this->messageFromDecision($decision), 'type' => 'error'];
        }

        $result = $this->seal->runAuthorized(
            fn (): array => $this->inner->uploadPhoto($request, $jobId, $employeeId)
        );

        $user = $request->user();
        if (($result['ok'] ?? false) && $user instanceof Employee) {
            $this->uiMutationRecorder->recordSuccessfulUiMutation(
                $user,
                $request,
                FlowCrewUiMutationRecorder::legacyIntentFromTransitionJob($cmd),
                'Photo uploaded',
                [],
            );
        }

        return $result;
    }

    public function addSmartNote(Request $request, int $jobId, int $employeeId): ?object
    {
        $cmd = TransitionJobCommand::employeeSheet('add_smart_note', $jobId, $employeeId);
        $decision = $this->gate->approve($cmd);
        if (! $decision->isApproved()) {
            abort(422, $this->messageFromDecision($decision));
        }

        $result = $this->seal->runAuthorized(
            fn (): ?object => $this->inner->addSmartNote($request, $jobId, $employeeId)
        );

        $user = $request->user();
        if ($result !== null && $user instanceof Employee) {
            $this->uiMutationRecorder->recordSuccessfulUiMutation(
                $user,
                $request,
                FlowCrewUiMutationRecorder::legacyIntentFromTransitionJob($cmd),
                'Smart note added',
                [],
            );
        }

        return $result;
    }

    public function resolveSmartNote(int $jobId, int $noteId, int $employeeId): string
    {
        $request = request();
        $cmd = TransitionJobCommand::employeeSheet('resolve_smart_note', $jobId, $employeeId);
        $decision = $this->gate->approve($cmd);
        if (! $decision->isApproved()) {
            abort(403, $this->messageFromDecision($decision));
        }

        $result = $this->seal->runAuthorized(
            fn (): string => $this->inner->resolveSmartNote($jobId, $noteId, $employeeId)
        );

        if ($result === 'ok' && $request instanceof Request) {
            $user = $request->user();
            if ($user instanceof Employee) {
                $this->uiMutationRecorder->recordSuccessfulUiMutation(
                    $user,
                    $request,
                    FlowCrewUiMutationRecorder::legacyIntentFromTransitionJob($cmd),
                    'Smart note resolved',
                    ['note_id' => $noteId],
                );
            }
        }

        return $result;
    }

    private function messageFromDecision(KaironDecision $decision): string
    {
        return $decision->reason !== '' ? $decision->reason : 'Blocked by Kairon.';
    }
}
