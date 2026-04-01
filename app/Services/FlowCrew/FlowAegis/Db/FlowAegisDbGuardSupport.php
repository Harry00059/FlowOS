<?php

declare(strict_types=1);

namespace App\Services\FlowCrew\FlowAegis\Db;

use App\Services\FlowCrew\FlowCrewContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * O(1) single-table reads, no joins. Fail-safe for missing schema or DB errors.
 */
final class FlowAegisDbGuardSupport
{
    /**
     * @param  array{intent:string,entity:string,entity_id:int|null,payload:array<string,mixed>,confidence:float}  $legacyIntent
     * @return array{kind: string, id: int}|null
     */
    public function resolveEntity(FlowCrewContext $context, array $legacyIntent): ?array
    {
        unset($legacyIntent);
        $id = (int) ($context->legacyIntent['entity_id'] ?? 0);
        if ($id <= 0) {
            return null;
        }

        $entity = mb_strtolower(trim((string) ($context->legacyIntent['entity'] ?? '')));
        if ($entity === '' || $entity === 'job' || $entity === 'order') {
            return ['kind' => 'job', 'id' => $id];
        }

        return null;
    }

    /**
     * @param  array{kind: string, id: int}|null  $entity
     * @return array<string, scalar|null>|null Flat state or null if unavailable / skipped
     */
    public function safeFetchEntityState(?array $entity): ?array
    {
        if ($entity === null || ($entity['kind'] ?? '') !== 'job') {
            return null;
        }

        $jobId = (int) ($entity['id'] ?? 0);
        if ($jobId <= 0) {
            return null;
        }

        try {
            if (! Schema::hasTable('jobs')) {
                return null;
            }

            $cols = ['id'];
            foreach (['status', 'total_amount', 'purchase_cost', 'margin'] as $c) {
                if (Schema::hasColumn('jobs', $c)) {
                    $cols[] = $c;
                }
            }

            $row = DB::table('jobs')->where('id', $jobId)->first($cols);
            if ($row === null) {
                return null;
            }

            $arr = (array) json_decode(json_encode($row), true);

            return is_array($arr) ? $arr : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>|null  $after
     * @return array{changed: array<string, mixed>, missing: bool}
     */
    public function computeSafeDiff(?array $before, ?array $after): array
    {
        $beforeState = [];
        if (is_array($before) && isset($before['state']) && is_array($before['state'])) {
            $beforeState = $before['state'];
        }

        $afterState = [];
        if (is_array($after) && isset($after['state']) && is_array($after['state'])) {
            $afterState = $after['state'];
        }

        /** @var array<string, mixed> $changed */
        $changed = array_diff_assoc($afterState, $beforeState);

        return [
            'changed' => $changed,
            'missing' => $afterState === [],
        ];
    }

    /**
     * @param  array<string, scalar|null>  $state
     * @return array{cost: float, revenue: float, margin: float}
     */
    public function extractEconomics(array $state): array
    {
        $revenue = isset($state['total_amount']) ? (float) $state['total_amount'] : 0.0;
        $cost = isset($state['purchase_cost']) ? (float) $state['purchase_cost'] : 0.0;
        $marginStored = isset($state['margin']) ? (float) $state['margin'] : ($revenue - $cost);

        return [
            'cost' => $cost,
            'revenue' => $revenue,
            'margin' => $marginStored,
        ];
    }

    public function economicMarginPercentThreshold(): float
    {
        $v = config('flowaegis.economic_margin_pct_threshold', 70);

        return max(0.0, min(100.0, (float) $v));
    }
}
