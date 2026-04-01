<?php

declare(strict_types=1);

namespace App\Services\Flow;

use App\Models\Employee;
use Illuminate\Http\Request;
use InvalidArgumentException;

/**
 * Routes FlowChat legacy intents to domain executors (execution layer after Kairon).
 */
final class AeronService
{
    public function __construct(
        private readonly QueryExecutor $queryExecutor,
        private readonly FlowOpsExecutor $flowOpsExecutor,
        private readonly FlowApexExecutor $flowApexExecutor,
    ) {}

    /**
     * @param  array{intent:string,entity:string,entity_id:int|null,payload:array<string,mixed>,confidence:float}  $intent
     * @param  array{user: Employee, request: Request}  $data
     * @return array{type:string,text:string,data:array<string,mixed>,actions:array<int,array<string,mixed>>}
     */
    public function route(array $intent, array $data): array
    {
        $user = $data['user'] ?? null;
        $request = $data['request'] ?? null;
        if (! $user instanceof Employee || ! $request instanceof Request) {
            throw new InvalidArgumentException('route() requires data["user"] (Employee) and data["request"] (Request).');
        }

        $name = (string) ($intent['intent'] ?? '');
        /** @var array<string, string> $map */
        $map = (array) config('flowos_intents', []);
        $bucket = $map[$name] ?? null;

        return match ($bucket) {
            'query' => $this->queryExecutor->execute($user, $intent, $request),
            'ops' => $this->flowOpsExecutor->execute($user, $intent, $request),
            'apex' => $this->flowApexExecutor->execute($user, $intent, $request),
            default => [
                'type' => 'error',
                'text' => 'Unsupported command.',
                'data' => [
                    'intent' => $name,
                    'routing' => 'unmapped',
                ],
                'actions' => [],
            ],
        };
    }
}
