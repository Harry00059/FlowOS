<?php

declare(strict_types=1);

namespace App\Services\Kairon\Commands;

use App\Services\Kairon\KaironCommandContext;
use App\Services\Kairon\KaironDriftSnapshot;

final readonly class TransitionJobCommand implements KaironCommand
{
    public function __construct(
        public string $surface,
        public string $operation,
        public int $jobId,
        public int $actorEmployeeId,
        public ?string $toStatus = null,
        public ?KaironDriftSnapshot $driftSnapshot = null,
        public ?KaironCommandContext $context = null,
    ) {}

    public static function employeeSheet(
        string $operation,
        int $jobId,
        int $actorId,
        ?string $toStatus = null,
        ?KaironDriftSnapshot $driftSnapshot = null,
        ?KaironCommandContext $context = null,
    ): self {
        return new self('employee_sheet', $operation, $jobId, $actorId, $toStatus, $driftSnapshot, $context);
    }

    public static function generalJobView(
        string $operation,
        int $jobId,
        int $actorId,
        ?string $toStatus = null,
        ?KaironDriftSnapshot $driftSnapshot = null,
        ?KaironCommandContext $context = null,
    ): self {
        return new self('general_job_view', $operation, $jobId, $actorId, $toStatus, $driftSnapshot, $context);
    }

    public static function cpJobView(
        string $operation,
        int $jobId,
        int $actorId,
        ?KaironDriftSnapshot $driftSnapshot = null,
        ?KaironCommandContext $context = null,
    ): self {
        return new self('cp_job_view', $operation, $jobId, $actorId, null, $driftSnapshot, $context);
    }

    public static function flowChat(
        string $operation,
        int $jobId,
        int $actorId,
        ?string $toStatus = null,
        ?KaironDriftSnapshot $driftSnapshot = null,
        ?KaironCommandContext $context = null,
    ): self {
        return new self('flow_chat', $operation, $jobId, $actorId, $toStatus, $driftSnapshot, $context);
    }
}
