<?php

declare(strict_types=1);

namespace App\Services\FlowCrew;

/**
 * Outcome of a FlowCrew orchestration: pipeline-shaped response plus trace and context.
 */
final class FlowCrewResult
{
    /**
     * @param  array{type: string, text: string, data: array<string, mixed>, actions: array<int, array<string, mixed>>}  $response
     */
    public function __construct(
        public readonly array $response,
        public readonly FlowCrewTrace $trace,
        public readonly FlowCrewContext $context,
        public readonly ?FlowAegisResult $flowAegis = null,
    ) {}
}
