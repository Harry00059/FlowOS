<?php

declare(strict_types=1);

namespace App\Services\FlowCrew;

use App\Models\Employee;
use App\Services\Kairon\Commands\CreateInvoiceCommand;
use App\Services\Kairon\Commands\CreateJobCommand;
use App\Services\Kairon\Commands\RecordPaymentCommand;
use App\Services\Kairon\Commands\TransitionJobCommand;
use App\Services\Kairon\KaironDecision;
use App\Services\Kairon\KaironExecutionSeal;
use App\Services\Lyra\LyraTruthRecorderContract;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * After {@see KaironExecutionSeal} runs a domain mutation from HTTP, records the same
 * FlowCrew trace + FlowAegis finalize + Lyra row as chat — without calling Aeron (work already done).
 *
 * Legacy intent shape: intent UI_* , entity + entity_id when known, payload holds surface/operation/channel, etc.
 */
final class FlowCrewUiMutationRecorder
{
    public function __construct(
        private readonly FlowAegis $flowAegis,
        private readonly LyraTruthRecorderContract $lyraTruthRecorder,
    ) {}

    /**
     * @param  array{intent:string,entity:string,entity_id:int|null,payload:array<string,mixed>,confidence:float}  $legacyIntent
     * @param  array<string, mixed>  $metadata
     */
    public function recordSuccessfulUiMutation(
        Employee $user,
        Request $request,
        array $legacyIntent,
        string $summaryText,
        array $metadata = [],
    ): void {
        if (! (bool) config('flowcrew.record_ui_mutations', true)) {
            return;
        }

        $pack = [
            'parser_raw' => [],
            'normalized' => array_merge([
                'origin' => 'http_ui',
                'route' => $request->route()?->getName(),
            ], $metadata),
        ];

        $rawMessage = $this->syntheticRawMessage($request, $legacyIntent);

        $trace = new FlowCrewTrace;
        $trace->crewContext = new FlowCrewContext($user, $request, $pack, $legacyIntent, $rawMessage, $metadata);
        $trace->captureInput((int) $user->id, $rawMessage, $legacyIntent, $pack);
        $trace->domMutationViaUi = true;
        $trace->markSealValid(true);

        $this->flowAegis->beginAssessment($trace);
        $this->flowAegis->preIntent($trace, $rawMessage, $legacyIntent, $pack);
        $this->flowAegis->postIona($trace, $pack, $rawMessage, $legacyIntent);

        $trace->recordKairon(KaironDecision::approved('ui_mutation_kairon_pre_approved'));
        $trace->traceDecision = 'approved';
        $trace->markExecutionStarted();
        $trace->markExecutionCompleted();

        $response = [
            'type' => 'success',
            'text' => $summaryText,
            'data' => array_merge(['origin' => 'http_ui'], $metadata),
            'actions' => [],
        ];

        if ((bool) config('flowcrew.aegis_post_ui_verify', false)) {
            $this->flowAegis->postExecution($trace, $response, $legacyIntent);
        }

        $response['flow_aegis_meta'] = [
            'http_status' => 200,
            'execution_path' => 'ui_mutation_after_seal',
            'payload_type' => 'success',
        ];
        $aegis = $this->flowAegis->finalize($trace, $response, $legacyIntent);
        unset($response['flow_aegis_meta']);
        $trace->flowAegisResult = $aegis;

        $trace->finalizeStructuredTraceV11($response);
        $trace->lyraResponseSnapshot = $response;

        $this->lyraTruthRecorder->record($trace);

        Log::info('flowcrew.ui_mutation', [
            'intent' => $legacyIntent['intent'] ?? '',
            'entity_id' => $legacyIntent['entity_id'] ?? null,
        ]);
    }

    /**
     * @return array{intent:string,entity:string,entity_id:int|null,payload:array<string,mixed>,confidence:float}
     */
    public static function legacyIntentFromTransitionJob(TransitionJobCommand $cmd): array
    {
        return [
            'intent' => 'UI_JOB_TRANSITION',
            'entity' => 'job',
            'entity_id' => $cmd->jobId > 0 ? $cmd->jobId : null,
            'payload' => [
                'surface' => $cmd->surface,
                'operation' => $cmd->operation,
                'to_status' => $cmd->toStatus,
                'actor_employee_id' => $cmd->actorEmployeeId,
            ],
            'confidence' => 1.0,
        ];
    }

    /**
     * @return array{intent:string,entity:string,entity_id:int|null,payload:array<string,mixed>,confidence:float}
     */
    public static function legacyIntentFromCreateInvoice(CreateInvoiceCommand $cmd): array
    {
        $jobId = $cmd->jobId;

        return [
            'intent' => 'UI_INVOICE_CREATE',
            'entity' => 'invoice',
            'entity_id' => is_int($jobId) && $jobId > 0 ? $jobId : null,
            'payload' => [
                'channel' => $cmd->channel,
                'actor_employee_id' => $cmd->actorEmployeeId,
            ],
            'confidence' => 1.0,
        ];
    }

    /**
     * @return array{intent:string,entity:string,entity_id:int|null,payload:array<string,mixed>,confidence:float}
     */
    public static function legacyIntentFromCreateJob(CreateJobCommand $cmd, int $createdJobId): array
    {
        return [
            'intent' => 'UI_JOB_CREATE',
            'entity' => 'job',
            'entity_id' => $createdJobId > 0 ? $createdJobId : null,
            'payload' => [
                'actor_employee_id' => $cmd->actorEmployeeId,
            ],
            'confidence' => 1.0,
        ];
    }

    /**
     * @return array{intent:string,entity:string,entity_id:int|null,payload:array<string,mixed>,confidence:float}
     */
    public static function legacyIntentFromRecordPayment(RecordPaymentCommand $cmd): array
    {
        $invoiceId = (int) ($cmd->validated['invoice_id'] ?? 0);

        return [
            'intent' => 'UI_INVOICE_PAYMENT',
            'entity' => 'invoice',
            'entity_id' => $invoiceId > 0 ? $invoiceId : null,
            'payload' => [
                'action' => $cmd->action,
                'actor_employee_id' => $cmd->actorEmployeeId,
            ],
            'confidence' => 1.0,
        ];
    }

    /**
     * @return array{intent:string,entity:string,entity_id:int|null,payload:array<string,mixed>,confidence:float}
     */
    public static function legacyIntentForInvoiceSoftDelete(int $actorEmployeeId, int $invoiceId): array
    {
        return [
            'intent' => 'UI_INVOICE_SOFT_DELETE',
            'entity' => 'invoice',
            'entity_id' => $invoiceId,
            'payload' => [
                'actor_employee_id' => $actorEmployeeId,
            ],
            'confidence' => 1.0,
        ];
    }

    /**
     * @param  array{intent:string,entity:string,entity_id:int|null,payload:array<string,mixed>,confidence:float}  $legacyIntent
     */
    private function syntheticRawMessage(Request $request, array $legacyIntent): string
    {
        $route = (string) ($request->route()?->getName() ?? '');
        $intent = (string) ($legacyIntent['intent'] ?? '');

        return sprintf('[http_ui:%s] %s', $route !== '' ? $route : 'unknown', $intent);
    }
}
