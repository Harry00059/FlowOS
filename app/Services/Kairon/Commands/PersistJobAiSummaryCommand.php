<?php

declare(strict_types=1);

namespace App\Services\Kairon\Commands;

final readonly class PersistJobAiSummaryCommand implements KaironCommand
{
    public function __construct(
        public int $actorEmployeeId,
        public int $jobId,
        public bool $regenerate,
    ) {}
}
