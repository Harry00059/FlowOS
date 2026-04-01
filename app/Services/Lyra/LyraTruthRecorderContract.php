<?php

declare(strict_types=1);

namespace App\Services\Lyra;

use App\Services\FlowCrew\FlowCrewTrace;

interface LyraTruthRecorderContract
{
    public function record(FlowCrewTrace $trace): void;
}
