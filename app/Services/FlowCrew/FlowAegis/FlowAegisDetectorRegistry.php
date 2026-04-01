<?php

declare(strict_types=1);

namespace App\Services\FlowCrew\FlowAegis;

use App\Services\FlowCrew\FlowAegis\Detectors\FlowAegisDetectorInterface;
use App\Services\FlowCrew\FlowCrewContext;
use App\Services\FlowCrew\FlowCrewTrace;

/**
 * @phpstan-type PhaseKey 'pre_intent'|'post_iona'|'pre_execution_guard'|'kairon'|'post_execution'|'post_execution_guard'
 */
final class FlowAegisDetectorRegistry
{
    /** @var array<string, list<FlowAegisDetectorInterface>> */
    private array $byPhase;

    /**
     * @param  array<string, list<FlowAegisDetectorInterface>>  $byPhase
     */
    public function __construct(array $byPhase = [])
    {
        $this->byPhase = $byPhase;
    }

    /**
     * @param  PhaseKey  $phase
     * @return list<FlowAegisSignal>
     */
    public function runPhase(string $phase, FlowCrewContext $context, FlowCrewTrace $trace): array
    {
        $out = [];
        foreach ($this->byPhase[$phase] ?? [] as $detector) {
            $signal = $detector->analyze($context, $trace);
            if ($signal !== null) {
                $out[] = $signal;
            }
        }

        return $out;
    }
}
