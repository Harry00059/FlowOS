<?php

declare(strict_types=1);

namespace App\Services\Kairon;

use App\Services\Kairon\Commands\ConductorNormalizedGateCommand;

/**
 * Single adapter from FlowConductor normalized contract → gate command (chat / API / UI alignment).
 */
final class KaironCommandFactory
{
    /**
     * @param  array<string, mixed>  $normalized
     */
    public static function fromNormalized(
        array $normalized,
        string $flowIntentKey,
        string $flowTraceId,
        ?KaironCommandContext $context = null,
    ): ConductorNormalizedGateCommand {
        $ctx = $context ?? KaironCommandContext::forConductor($flowTraceId);

        return new ConductorNormalizedGateCommand($flowIntentKey, $normalized, $flowTraceId, $ctx);
    }
}
