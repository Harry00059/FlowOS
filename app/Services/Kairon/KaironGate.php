<?php

declare(strict_types=1);

namespace App\Services\Kairon;

use App\Services\Kairon\Commands\KaironCommand;

interface KaironGate
{
    /**
     * Centralized policy decision. Context may be omitted; commands may embed {@see KaironCommandContext}.
     */
    public function decide(KaironCommand $command, ?KaironCommandContext $context = null): KaironDecision;

    public function approve(KaironCommand $command): KaironDecision;

    /**
     * Re-check drift snapshot captured at approval before domain execution (no mutations).
     */
    public function assertNoDrift(KaironCommand $command): void;
}
