<?php

declare(strict_types=1);

namespace App\Services\FlowCrew;

use App\Models\Employee;
use App\Services\FlowCrew\FlowAegis\FlowAegisScoringEngine;
use App\Services\Kairon\FlowChatExecutionPipeline;
use App\Services\Kairon\KaironDecision;
use App\Services\Lyra\LyraTruthRecorderContract;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * FlowCrew is the orchestration layer responsible for managing the full execution lifecycle from FlowChat to Aeron via Conductor, IONA, and Kairon.
 */
final class FlowCrewOrchestrator
{
    public function __construct(
        private readonly FlowChatExecutionPipeline $pipeline,
        private readonly FlowAegis $flowAegis,
        private readonly LyraTruthRecorderContract $lyraTruthRecorder,
    ) {}

    /**
     * @param  array<string, mixed>  $pack
     * @param  array{intent:string,entity:string,entity_id:int|null,payload:array<string,mixed>,confidence:float}  $legacyIntent
     * @param  array<string, mixed>  $metadata
     */
    public function handle(
        Employee $user,
        array $legacyIntent,
        Request $request,
        array &$pack,
        string $rawMessage,
        array $metadata = [],
    ): FlowCrewResult {
        $context = new FlowCrewContext($user, $request, $pack, $legacyIntent, $rawMessage, $metadata);
        $trace = new FlowCrewTrace;
        $trace->crewContext = $context;
        $this->flowAegis->beginAssessment($trace);
        $this->flowAegis->preIntent($trace, $rawMessage, $legacyIntent, $pack);
        $response = $this->pipeline->run($user, $legacyIntent, $request, $pack, $rawMessage, $trace);
        $context->pack = $pack;
        $context->normalizedPostIona = $trace->normalizedPostIona;

        $response['flow_aegis_meta'] = $this->buildFlowAegisMetaForFinalize($trace, $response);
        $aegis = $this->flowAegis->finalize($trace, $response, $legacyIntent);
        unset($response['flow_aegis_meta']);

        $trace->finalizeStructuredTraceV11($response);

        $trace->lyraResponseSnapshot = $response;
        $this->lyraTruthRecorder->record($trace);

        $buf = $trace->flowAegisBuffer;
        if ($buf !== null
            && FlowAegisScoringEngine::shouldRecommendConfirmationAfterExecution($buf)) {
            $data = $response['data'] ?? [];
            if (! is_array($data)) {
                $data = [];
            }
            $data['flow_aegis_post_execution'] = [
                'advisory' => 'recommend_confirmation',
                'reason' => FlowAegis::POST_EXECUTION_TRUTH_ADVISORY,
            ];
            $response['data'] = $data;
        }

        Log::info('flowcrew.trace', $trace->toArray());

        return new FlowCrewResult($response, $trace, $context, $aegis);
    }

    /**
     * Gate-only path; does not log FlowCrew traces (may be called multiple times per user message).
     *
     * @param  array<string, mixed>  $pack
     * @param  array{intent:string,entity:string,entity_id:int|null,payload:array<string,mixed>,confidence:float}  $legacyIntent
     */
    public function preflight(
        Employee $user,
        array $legacyIntent,
        Request $request,
        array &$pack,
        string $rawMessage,
    ): KaironDecision {
        return $this->pipeline->preflightDecision($user, $legacyIntent, $request, $pack, $rawMessage, null);
    }

    /**
     * @param  array{type: string, text: string, data: array<string, mixed>, actions: array<int, array<string, mixed>>}  $response
     * @return array{http_status: int, execution_path: string, payload_type: string}
     */
    private function buildFlowAegisMetaForFinalize(FlowCrewTrace $trace, array $response): array
    {
        $payloadType = (string) ($response['type'] ?? '');
        if ($trace->aeronInvoked) {
            return [
                'http_status' => ($payloadType === 'error') ? 400 : 200,
                'execution_path' => 'executed',
                'payload_type' => $payloadType,
            ];
        }

        if ($trace->kaironStatus === 'requires_confirmation' || $payloadType === 'confirmation_required') {
            return [
                'http_status' => 200,
                'execution_path' => 'selection',
                'payload_type' => $payloadType,
            ];
        }

        if ($trace->kaironStatus === 'blocked' || $trace->kaironStatus === 'skipped') {
            return [
                'http_status' => ($payloadType === 'error') ? 400 : 200,
                'execution_path' => 'blocked',
                'payload_type' => $payloadType,
            ];
        }

        return [
            'http_status' => ($payloadType === 'error') ? 400 : 200,
            'execution_path' => 'no_execution',
            'payload_type' => $payloadType,
        ];
    }
}
