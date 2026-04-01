<?php

declare(strict_types=1);

namespace App\Services\Flow;

use App\Models\Employee;
use App\Services\Execution\CustomerExecutionAdapter;
use Illuminate\Http\Request;

/**
 * Financial / domain-shaped FlowChat responses and regulated creates (customer, etc.).
 */
final class FlowApexExecutor
{
    public function __construct(
        private readonly CustomerExecutionAdapter $customerExecution,
    ) {}

    /**
     * @param  array{intent:string,entity:string,entity_id:int|null,payload:array<string,mixed>,confidence:float}  $intent
     * @return array{type:string,text:string,data:array<string,mixed>,actions:array<int,array<string,mixed>>}
     */
    public function execute(Employee $user, array $intent, Request $request): array
    {
        ExecutionSealAssertion::assertPayloadSealApproved($intent);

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
            'CREATE_CUSTOMER' => $this->createCustomer($user, $intent, $request),
            'CREATE_INVOICE' => [
                'type' => 'message',
                'text' => 'Invoice creation from this channel is not wired yet. Use the billing UI.',
                'data' => [],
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

    /**
     * @param  array{intent:string,entity:string,entity_id:int|null,payload:array<string,mixed>,confidence:float}  $intent
     * @return array{type:string,text:string,data:array<string,mixed>,actions:array<int,array<string,mixed>>}
     */
    private function createCustomer(Employee $user, array $intent, Request $request): array
    {
        return $this->customerExecution->createFromFlowIntent($user, $intent, $request);
    }
}
