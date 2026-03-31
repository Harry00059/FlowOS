<?php

declare(strict_types=1);

namespace App\Services\Kairon\Commands;

use App\Services\Kairon\KaironCommandContext;
use App\Services\Kairon\KaironDriftSnapshot;

final readonly class RecordPaymentCommand implements KaironCommand
{
    /**
     * @param  array<string, mixed>  $validated
     */
    public function __construct(
        public int $actorEmployeeId,
        public string $action,
        public array $validated,
        public ?KaironDriftSnapshot $driftSnapshot = null,
        public ?KaironCommandContext $context = null,
    ) {}

    /**
     * @param  array<string, mixed>  $validated
     */
    public static function fromHttp(int $actorEmployeeId, array $validated): self
    {
        return new self(
            $actorEmployeeId,
            trim((string) ($validated['action'] ?? '')),
            $validated,
        );
    }
}
