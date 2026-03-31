<?php

declare(strict_types=1);

namespace App\Services\Kairon\Guards;

use App\Contracts\CreatesJobs;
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
    ) {}

    /**
     * @param  array<string, mixed>  $validated
     * @return array{id: int, short_code: string, service_type: string, show_post_create_modal: bool}
     */
    public function create(Request $request, int $employeeId, array $validated): array
    {
        $decision = $this->gate->approve(new CreateJobCommand($employeeId, $validated));
        if (! $decision->isApproved()) {
            throw new \InvalidArgumentException(
                $decision->reason !== '' ? $decision->reason : 'Job creation blocked by Kairon.'
            );
        }

        return $this->seal->runAuthorized(fn (): array => $this->inner->create($request, $employeeId, $validated));
    }
}
