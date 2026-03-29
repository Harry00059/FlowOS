<?php

declare(strict_types=1);

namespace App\Services\FlowLogos;

use App\Models\Employee;
use App\Services\JobService;
use Illuminate\Http\Request;

final class EntityResolver
{
    public function __construct(
        private readonly JobService $jobs,
    ) {}

    /**
     * @param  array{intent:string,entity:string,entity_id:int|null,payload:array<string,mixed>,confidence:float}  $intent
     * @return array{resolved:bool,intent:array<string,mixed>,selection?:array{type:string,text:string,data:array<string,mixed>,actions:array<int,array<string,mixed>>}}
     */
    public function resolve(Employee $user, array $intent, Request $request): array
    {
        if (($intent['intent'] ?? '') !== 'UPDATE_STATUS' || (int) ($intent['entity_id'] ?? 0) > 0) {
            return ['resolved' => true, 'intent' => $intent];
        }

        $clone = Request::create($request->path(), 'GET', array_merge($request->query(), ['status' => 'Pending']));
        $clone->setUserResolver(fn () => $user);
        $payload = $this->jobs->employeeIndexPayload($clone);
        $jobs = collect($payload['jobs'] ?? [])->take(5)->values();

        $options = $jobs->map(function ($row): array {
            $jobId = (int) ($row['id'] ?? 0);
            $number = (string) ($row['job_number'] ?? ('#'.$jobId));
            $customer = (string) ($row['customer_name'] ?? 'Unknown');

            return [
                'id' => $jobId,
                'label' => sprintf('Order %s - %s', $number, $customer),
                'value' => sprintf('mark order %d %s', $jobId, (string) ($row['status'] ?? 'pending')),
            ];
        })->all();

        return [
            'resolved' => false,
            'intent' => $intent,
            'selection' => [
                'type' => 'selection',
                'text' => 'Select an order.',
                'data' => [
                    'options' => $options,
                ],
                'actions' => [],
            ],
        ];
    }
}
