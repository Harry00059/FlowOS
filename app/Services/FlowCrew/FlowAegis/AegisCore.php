<?php

declare(strict_types=1);

namespace App\Services\FlowCrew\FlowAegis;

use App\Models\Employee;
use App\Services\FlowCrew\FlowAegis\Db\FlowAegisDbGuardSupport;
use App\Services\FlowCrew\FlowAegisBuffer;
use App\Services\FlowCrew\FlowCrewTrace;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Validation, permissions, and pre-execution DB guard orchestration.
 */
final class AegisCore
{
    public function __construct(
        private readonly FlowAegisDbGuardSupport $dbGuard,
        private readonly AegisSignals $signals,
    ) {}

    public function isEnabled(): bool
    {
        return (bool) config('flowaegis.enabled', true);
    }

    public function beginAssessment(FlowCrewTrace $trace): void
    {
        $trace->flowAegisExplicitlyStarted = true;
        $trace->flowAegisBuffer = new FlowAegisBuffer;
        $trace->flowAegisPhases = [];
        $trace->flowAegisResult = null;
        $trace->flowAegisSummary = null;
        $trace->flowAegisPerf = null;
        $trace->recordFlowAegisTrace('begin', ['phase' => 'assessment_start']);
    }

    public function ensureBuffer(FlowCrewTrace $trace): FlowAegisBuffer
    {
        if ($trace->flowAegisBuffer === null) {
            if (! $trace->flowAegisExplicitlyStarted) {
                Log::warning('flow_aegis.lazy_buffer_initialized', [
                    'message' => 'FlowAegis beginAssessment was not called; buffer was created lazily. Integrity phases may be incomplete.',
                ]);
            }
            $trace->flowAegisBuffer = new FlowAegisBuffer;
        }

        return $trace->flowAegisBuffer;
    }

    /**
     * Read-only Aeron shortcuts: validate caller scope before routing to query executors.
     *
     * @param  array<string, mixed>  $intent  Legacy intent shape (must include intent key when present)
     * @return array{allowed: bool, reason: ?string, pre_read_guard?: array<string, mixed>}
     */
    public function preReadGuard(Authenticatable $user, array $intent, Request $request): array
    {
        unset($request);
        $meta = [
            'intent' => $intent['intent'] ?? $intent['name'] ?? null,
            'user_class' => $user::class,
        ];

        if ($user instanceof Employee) {
            $st = strtolower(trim((string) ($user->status ?? 'active')));
            if ($st !== '' && ! in_array($st, ['active', 'enabled', '1'], true)) {
                return [
                    'allowed' => false,
                    'reason' => 'Read access denied: account is not active.',
                    'pre_read_guard' => array_merge($meta, ['check' => 'employee_status']),
                ];
            }
        }

        return [
            'allowed' => true,
            'reason' => null,
            'pre_read_guard' => array_merge($meta, ['check' => 'ok']),
        ];
    }

    /**
     * @param  array{intent:string,entity:string,entity_id:int|null,payload:array<string,mixed>,confidence:float}  $legacyIntent
     * @param  array<string, mixed>  $pack
     */
    public function preExecutionGuard(FlowCrewTrace $trace, array $pack, array $legacyIntent): void
    {
        if (! $this->isEnabled()) {
            return;
        }

        try {
            unset($pack);
            if (! $this->shouldRunDbGuardForIntent($legacyIntent)) {
                return;
            }
            $b = $this->ensureBuffer($trace);
            $ctx = $trace->crewContext;
            if ($ctx === null || ! Schema::hasTable('jobs')) {
                return;
            }

            $t0 = microtime(true);
            $entity = $this->dbGuard->resolveEntity($ctx, $legacyIntent);
            $ctx->resolvedEntity = $entity;
            $state = $this->dbGuard->safeFetchEntityState($entity);
            $this->addPerfMs($trace, 'pre_db_snapshot_ms', $t0);
            $b->dbSnapshotBefore = [
                'entity' => $entity,
                'state' => $state,
            ];

            $phaseSignals = $this->signals->collectPhaseSignals('pre_execution_guard', $trace, $b);
            $this->signals->finalizePhaseSnapshot($trace, 'pre_execution_guard', $phaseSignals, $b);
        } catch (\Throwable) {
            // fail-safe: never disrupt pipeline
        }
    }

    /**
     * @param  array{intent:string,entity:string,entity_id:int|null,payload:array<string,mixed>,confidence:float}  $legacyIntent
     */
    public function shouldRunDbGuardForIntent(array $legacyIntent): bool
    {
        if ((int) ($legacyIntent['entity_id'] ?? 0) <= 0) {
            return false;
        }

        return in_array((string) ($legacyIntent['intent'] ?? ''), ['UPDATE_STATUS', 'PAYMENT_UPDATE', 'FLOW_DOMAIN_ACTION'], true);
    }

    public function shouldRunExpectedOutcomeComparison(FlowAegisBuffer $b, array $legacyIntent): bool
    {
        if (! $this->shouldRunDbGuardForIntent($legacyIntent)) {
            return false;
        }

        return $b->dbSnapshotBefore !== null
            && $b->dbSnapshotAfter !== null
            && $b->dbDiff !== null;
    }

    public function addPerfMs(FlowCrewTrace $trace, string $key, float $startedAtSeconds): void
    {
        if (! (bool) config('flowaegis.record_performance', false)) {
            return;
        }
        if ($trace->flowAegisPerf === null) {
            $trace->flowAegisPerf = [];
        }
        $trace->flowAegisPerf[$key] = round((microtime(true) - $startedAtSeconds) * 1000, 4);
    }
}
