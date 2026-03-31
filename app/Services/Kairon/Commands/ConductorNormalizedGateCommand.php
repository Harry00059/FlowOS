<?php

declare(strict_types=1);

namespace App\Services\Kairon\Commands;

use App\Services\Kairon\KaironCommandContext;

/**
 * Gate-only command built from FlowConductor normalized contract (engine step Kairon).
 *
 * @param  array<string, mixed>  $normalized
 */
final readonly class ConductorNormalizedGateCommand implements KaironCommand
{
    public function __construct(
        public string $flowIntentKey,
        public array $normalized,
        public string $flowTraceId,
        public ?KaironCommandContext $context = null,
    ) {}
}
