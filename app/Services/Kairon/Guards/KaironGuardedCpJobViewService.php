<?php

declare(strict_types=1);

namespace App\Services\Kairon\Guards;

use App\Models\Employee;
use App\Services\CpJobViewService;
use App\Services\Kairon\Commands\TransitionJobCommand;
use App\Services\Kairon\KaironExecutionSeal;
use App\Services\Kairon\KaironGate;
use Illuminate\Http\Request;

final class KaironGuardedCpJobViewService
{
    public function __construct(
        private readonly CpJobViewService $inner,
        private readonly KaironGate $gate,
        private readonly KaironExecutionSeal $seal,
    ) {}

    public function __call(string $name, array $arguments): mixed
    {
        return $this->inner->{$name}(...$arguments);
    }

    public function addProof(Request $request, int $jobId, int $empId): ?string
    {
        return $this->runGated('add_proof', $jobId, $empId, fn (): ?string => $this->inner->addProof($request, $jobId, $empId));
    }

    public function addTimelineUpdate(Request $request, object $job, int $jobId, int $empId): ?string
    {
        return $this->runGated('add_timeline', $jobId, $empId, fn (): ?string => $this->inner->addTimelineUpdate($request, $job, $jobId, $empId));
    }

    public function recordPayment(Request $request, int $jobId, Employee $user): ?string
    {
        return $this->runGated('record_payment_job', $jobId, (int) $user->id, fn (): ?string => $this->inner->recordPayment($request, $jobId, $user));
    }

    /**
     * @template T
     * @param  callable(): ?string  $callback
     */
    private function runGated(string $operation, int $jobId, int $actorId, callable $callback): ?string
    {
        $decision = $this->gate->approve(TransitionJobCommand::cpJobView($operation, $jobId, $actorId));
        if (! $decision->isApproved()) {
            return $decision->reason !== '' ? $decision->reason : 'Blocked by Kairon.';
        }

        return $this->seal->runAuthorized($callback);
    }
}
