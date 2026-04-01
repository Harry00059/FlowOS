<?php

declare(strict_types=1);

namespace App\Services\FlowCrew\Execution;

use App\Services\FlowCrew\FlowCrewContext;

/**
 * Intent-aware post-execution verification (extensible per action type).
 */
interface FlowAegisExecutionVerifierInterface
{
    /**
     * @param  array{intent:string,entity:string,entity_id:int|null,payload:array<string,mixed>,confidence:float}  $legacyIntent
     * @param  array<string, mixed>|null  $postIonaNormalized
     */
    public function supports(FlowCrewContext $context, array $legacyIntent, ?array $postIonaNormalized): bool;

    /**
     * @param  array{type: string, text: string, data: array<string, mixed>, actions: array<int, array<string, mixed>>}  $executionResult
     */
    public function verify(FlowCrewContext $context, array $executionResult): FlowAegisVerificationResult;
}
