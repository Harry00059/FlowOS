<?php

declare(strict_types=1);

namespace App\Services\Kairon\Commands;

final readonly class CreateJobCommand implements KaironCommand
{
    /**
     * @param  array<string, mixed>  $validated
     */
    public function __construct(
        public int $actorEmployeeId,
        public array $validated,
    ) {}
}
