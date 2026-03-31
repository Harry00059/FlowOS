<?php

declare(strict_types=1);

namespace App\Services\Flow;

use App\Models\Employee;
use Illuminate\Http\Request;

/**
 * Financial / domain-shaped FlowChat responses (non-mutating stubs in current channel).
 */
final class FlowApexExecutor
{
    /**
     * @param  array{intent:string,entity:string,entity_id:int|null,payload:array<string,mixed>,confidence:float}  $intent
     * @return array{type:string,text:string,data:array<string,mixed>,actions:array<int,array<string,mixed>>}
     */
    public function execute(Employee $user, array $intent, Request $request): array
    {
        return match ($intent['intent']) {
            'PAYMENT_UPDATE' => [
                'type' => 'message',
                'text' => 'Payment updates are not applied from this channel.',
                'data' => [],
                'actions' => [],
            ],
            'FLOW_DOMAIN_ACTION' => [
                'type' => 'message',
                'text' => 'Domain action approved and recorded.',
                'data' => [
                    'normalized_action' => (string) ($intent['payload']['normalized_action'] ?? ''),
                ],
                'actions' => [],
            ],
            default => [
                'type' => 'error',
                'text' => 'Unsupported command.',
                'data' => [],
                'actions' => [],
            ],
        };
    }
}
