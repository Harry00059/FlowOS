<?php

declare(strict_types=1);

namespace App\Services\Kairon\Commands;

use App\Services\Kairon\KaironCommandContext;

final readonly class ConversationExecuteCommand implements KaironCommand
{
    /**
     * @param  array<string, mixed>  $bridgeResult  Full FlowConductorIonBridge / conductor response row
     * @param  array<string, mixed>  $legacyIntent  Aeron-routed legacy intent shape
     */
    public function __construct(
        public array $bridgeResult,
        public array $legacyIntent,
        public string $rawMessage,
        public ?KaironCommandContext $context = null,
    ) {}
}
