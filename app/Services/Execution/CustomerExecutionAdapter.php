<?php

declare(strict_types=1);

namespace App\Services\Execution;

use App\Models\Employee;
use App\Services\Lyra\LyraEventStore;
use App\Services\Lyra\LyraEventType;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * FlowChat CREATE_CUSTOMER: optional internal API hop with direct-DB fallback.
 */
final class CustomerExecutionAdapter
{
    public function __construct(
        private readonly FlowCustomerDirectCreator $direct,
        private readonly LyraEventStore $lyraEvents,
    ) {}

    /**
     * @param  array{intent:string,entity:string,entity_id:int|null,payload:array<string,mixed>,confidence:float}  $intent
     * @return array{type:string,text:string,data:array<string,mixed>,actions:array<int,array<string,mixed>>}
     */
    public function createFromFlowIntent(Employee $user, array $intent, Request $request): array
    {
        unset($request);
        $payload = is_array($intent['payload'] ?? null) ? $intent['payload'] : [];

        if (! (bool) config('flowos.use_api', false)) {
            return $this->direct->create($user, $payload);
        }

        try {
            $viaApi = $this->createViaInternalApi($user, $payload);
            if ($viaApi !== null) {
                return $viaApi;
            }
        } catch (\Throwable $e) {
            Log::warning('flowos.customer_execution_adapter', [
                'message' => $e->getMessage(),
                'employee_id' => $user->id,
            ]);
        }

        return $this->direct->create($user, $payload);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{type:string,text:string,data:array<string,mixed>,actions:array<int,array<string,mixed>>}|null
     */
    private function createViaInternalApi(Employee $user, array $payload): ?array
    {
        $token = config('services.flowos.internal_api_token');
        if (! is_string($token) || $token === '') {
            return null;
        }

        $name = trim((string) ($payload['name'] ?? ''));
        $digits = preg_replace('/\D+/', '', (string) ($payload['phone'] ?? '')) ?? '';
        if (strlen($digits) >= 10) {
            $digits = substr($digits, -10);
        }
        if ($name === '' || strlen($digits) < 10) {
            return null;
        }

        $body = [
            'name' => $name,
            'mobile' => $digits,
        ];
        $address = trim((string) ($payload['address'] ?? ''));
        if ($address !== '') {
            $body['address'] = $address;
        }

        $url = $this->internalApiUrl('/api/v1/customers');
        $response = Http::acceptJson()
            ->timeout(60)
            ->withToken($token)
            ->withHeaders(['X-FlowOS-Employee-Id' => (string) $user->id])
            ->post($url, $body);

        if (! $response->successful()) {
            Log::warning('flowos.customer_execution_adapter', [
                'message' => 'Internal API customer create failed',
                'status' => $response->status(),
                'body' => $response->body(),
            ]);

            return null;
        }

        /** @var array<string, mixed>|null $json */
        $json = $response->json();
        if (! is_array($json) || empty($json['success'])) {
            Log::warning('flowos.customer_execution_adapter', [
                'message' => 'Internal API customer create returned unsuccessful envelope',
                'json' => $json,
            ]);

            return null;
        }

        $data = $json['data'] ?? null;
        if (! is_array($data)) {
            return null;
        }

        $newId = (int) ($data['customer_id'] ?? 0);
        if ($newId <= 0) {
            return null;
        }

        $this->lyraEvents->insert(
            LyraEventType::CUSTOMER_CREATED,
            null,
            'CREATE_CUSTOMER',
            'customer',
            $newId,
            'employee',
            (int) $user->id,
            ['name' => $name, 'phone' => $digits],
            ['customer_id' => $newId, 'name' => $name],
            'success',
            null,
            ['customer_id' => $newId],
            null,
            null,
            'user',
            'high',
        );

        return [
            'type' => 'success',
            'text' => sprintf('Customer %s created (ID %d).', $name, $newId),
            'data' => [
                'customer_id' => $newId,
                'name' => $name,
                'phone' => $digits,
            ],
            'actions' => [],
        ];
    }

    private function internalApiUrl(string $path): string
    {
        $base = config('flowos.internal_api_base_url');
        $root = (is_string($base) && $base !== '') ? rtrim($base, '/') : rtrim((string) config('app.url'), '/');

        return $root.$path;
    }
}
