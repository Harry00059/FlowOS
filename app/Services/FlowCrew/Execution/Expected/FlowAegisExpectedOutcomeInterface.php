<?php

declare(strict_types=1);

namespace App\Services\FlowCrew\Execution\Expected;

use App\Services\FlowCrew\FlowCrewContext;

/**
 * Ordered generator: first {@see FlowAegisExpectedOutcomeRegistry} entry with supports() wins.
 */
interface FlowAegisExpectedOutcomeInterface
{
    /**
     * @param  array{intent:string,entity:string,entity_id:int|null,payload:array<string,mixed>,confidence:float}  $legacyIntent
     * @param  array<string, mixed>|null  $postIonaNormalized
     */
    public function supports(FlowCrewContext $context, array $legacyIntent, ?array $postIonaNormalized): bool;

    /**
     * @param  array<string, mixed>  $postIonaNormalized
     */
    public function expect(FlowCrewContext $context, array $postIonaNormalized): FlowAegisExpectedOutcome;
}
