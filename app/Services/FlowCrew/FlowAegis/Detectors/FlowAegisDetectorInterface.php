<?php

declare(strict_types=1);

namespace App\Services\FlowCrew\FlowAegis\Detectors;

use App\Services\FlowCrew\FlowAegis;
use App\Services\FlowCrew\FlowAegis\FlowAegisSignal;
use App\Services\FlowCrew\FlowCrewContext;
use App\Services\FlowCrew\FlowCrewTrace;

/**
 * Detectors emit {@see FlowAegisSignal}s only; {@see FlowAegis} aggregates and decides.
 */
interface FlowAegisDetectorInterface
{
    public function analyze(FlowCrewContext $context, FlowCrewTrace $trace): ?FlowAegisSignal;
}
