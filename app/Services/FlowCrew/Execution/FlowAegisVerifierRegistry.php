<?php

declare(strict_types=1);

namespace App\Services\FlowCrew\Execution;

use App\Services\FlowCrew\FlowCrewContext;

/**
 * Resolves the first supporting verifier for a FlowCrew execution (ordered list).
 */
final class FlowAegisVerifierRegistry
{
    /**
     * @param  list<FlowAegisExecutionVerifierInterface>  $verifiers
     */
    public function __construct(
        private readonly array $verifiers,
    ) {}

    /**
     * @param  array{intent:string,entity:string,entity_id:int|null,payload:array<string,mixed>,confidence:float}  $legacyIntent
     */
    public function resolve(
        FlowCrewContext $context,
        array $legacyIntent,
        ?array $postIonaNormalized,
    ): ?FlowAegisExecutionVerifierInterface {
        foreach ($this->verifiers as $verifier) {
            if ($verifier->supports($context, $legacyIntent, $postIonaNormalized)) {
                return $verifier;
            }
        }

        return null;
    }
}
