<?php

declare(strict_types=1);

namespace App\Services\FlowCrew\Execution\Expected;

use App\Services\FlowCrew\FlowCrewContext;

/**
 * Resolves the first supporting expected-outcome generator (same pattern as {@see FlowAegisVerifierRegistry}).
 */
final class FlowAegisExpectedOutcomeRegistry
{
    /**
     * @param  list<FlowAegisExpectedOutcomeInterface>  $generators
     */
    public function __construct(
        private readonly array $generators,
    ) {}

    /**
     * @param  array{intent:string,entity:string,entity_id:int|null,payload:array<string,mixed>,confidence:float}  $legacyIntent
     * @param  array<string, mixed>|null  $postIonaNormalized
     */
    public function resolve(
        FlowCrewContext $context,
        array $legacyIntent,
        ?array $postIonaNormalized,
    ): ?FlowAegisExpectedOutcomeInterface {
        foreach ($this->generators as $generator) {
            if ($generator->supports($context, $legacyIntent, $postIonaNormalized)) {
                return $generator;
            }
        }

        return null;
    }
}
