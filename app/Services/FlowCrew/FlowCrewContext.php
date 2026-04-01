<?php

declare(strict_types=1);

namespace App\Services\FlowCrew;

use App\Models\Employee;
use Illuminate\Http\Request;

/**
 * Carries HTTP and normalized contract state through a FlowCrew execution.
 */
final class FlowCrewContext
{
    /**
     * @param  array<string, mixed>  $pack
     * @param  array{intent:string,entity:string,entity_id:int|null,payload:array<string,mixed>,confidence:float}  $legacyIntent
     * @param  array<string, mixed>  $metadata  Extra orchestration metadata (e.g. pass reason, correlation ids).
     */
    public function __construct(
        public readonly Employee $user,
        public readonly Request $request,
        public array $pack,
        public readonly array $legacyIntent,
        public readonly string $rawMessage,
        public array $metadata = [],
    ) {}

    /** @var array<string, mixed>|null */
    public ?array $normalizedPostIona = null;

    /**
     * Optional resolved entity hint (e.g. pre-execution guard). Detectors read {@see FlowCrewTrace::$flowAegisBuffer} snapshots primarily.
     *
     * @var array{kind: string, id: int}|null
     */
    public ?array $resolvedEntity = null;
}
