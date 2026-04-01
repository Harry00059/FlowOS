<?php

declare(strict_types=1);

namespace App\Services\Kairon\Guards;

use App\Contracts\CreatesJobs;
use App\Models\Employee;
use App\Services\FlowCrew\FlowCrewUiMutationRecorder;
use App\Services\JobCreationService;
use App\Services\Kairon\Commands\CreateJobCommand;
use App\Services\Kairon\KaironExecutionSeal;
use App\Services\Kairon\KaironGate;
use Illuminate\Http\Request;

final class KaironGuardedJobCreationService implements CreatesJobs
{
    public function __construct(
        private readonly JobCreationService $inner,
        private readonly KaironGate $gate,
        private readonly KaironExecutionSeal $seal,
        private readonly FlowCrewUiMutationRecorder $uiMutationRecorder,
    ) {}

    /**
     * @param  array<string, mixed>  $validated
     * @return array{id: int, short_code: string, service_type: string, show_post_create_modal: bool}
     */
    public function create(Request $request, int $employeeId, array $validated): array
    {
        $cmd = new CreateJobCommand($employeeId, $validated);
        $decision = $this->gate->approve($cmd);
        if (! $decision->isApproved()) {
            throw new \InvalidArgumentException(
                $decision->reason !== '' ? $decision->reason : 'Job creation blocked by Kairon.'
            );
        }

        $result = $this->seal->runAuthorized(fn (): array => $this->inner->create($request, $employeeId, $validated));

        $user = $request->user();
        if ($user instanceof Employee) {
            $jobId = (int) ($result['id'] ?? 0);
            $this->uiMutationRecorder->recordSuccessfulUiMutation(
                $user,
                $request,
                FlowCrewUiMutationRecorder::legacyIntentFromCreateJob($cmd, $jobId),
                'Job created',
                ['job_id' => $jobId],
            );
        }

        return $result;
    }
}
