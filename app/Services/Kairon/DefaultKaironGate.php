<?php

declare(strict_types=1);

namespace App\Services\Kairon;

use App\Services\IONA\IonLinguisticGuards;
use App\Services\Kairon\Commands\ConductorNormalizedGateCommand;
use App\Services\Kairon\Commands\ConversationExecuteCommand;
use App\Services\Kairon\Commands\CreateInvoiceCommand;
use App\Services\Kairon\Commands\CreateJobCommand;
use App\Services\Kairon\Commands\KaironCommand;
use App\Services\Kairon\Commands\PersistJobAiSummaryCommand;
use App\Services\Kairon\Commands\RecordPaymentCommand;
use App\Services\Kairon\Commands\TransitionJobCommand;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Policy-only gate: reads DB for validation, never performs business mutations.
 */
final class DefaultKaironGate implements KaironGate
{
    private const REASON_APPROVED_CLEAR_INTENT = 'APPROVED_CLEAR_INTENT';

    private const REASON_CONFIRM_LOW_CONFIDENCE = 'CONFIRM_LOW_CONFIDENCE';

    private const REASON_CONFIRM_IONA_WARN = 'CONFIRM_IONA_WARN';

    private const REASON_NEGATION_INTENT_DETECTED = 'NEGATION_INTENT_DETECTED';

    private const REASON_BLOCK_UNKNOWN_INTENT = 'BLOCK_UNKNOWN_INTENT';

    private const REASON_BLOCK_INVALID_COMMAND = 'BLOCK_INVALID_COMMAND';

    /**
     * Mirrors FlowConductor fragment routing (read-only).
     *
     * @var array<string, string>
     */
    private const FRAGMENT_TO_FLOW_KEY = [
        'create_invoice' => 'create_invoice',
        'invoice' => 'create_invoice',
        'record_payment' => 'record_payment',
        'payment_update' => 'record_payment',
        'payment' => 'record_payment',
        'update_status' => 'update_status',
        'status_change' => 'update_status',
    ];

    public function __construct(
        private readonly KaironDecisionLogger $decisionLogger,
    ) {}

    public function approve(KaironCommand $command): KaironDecision
    {
        return $this->decide($command, $this->extractContext($command));
    }

    public function decide(KaironCommand $command, ?KaironCommandContext $context = null): KaironDecision
    {
        $ctx = $context ?? $this->extractContext($command);
        $decisionId = (string) Str::ulid();

        if (! $this->rateLimitAllows($command, $ctx)) {
            $d = KaironDecision::blocked(self::REASON_BLOCK_INVALID_COMMAND, ['Kairon rate limit: too many execution attempts for this user.']);
            $this->decisionLogger->log($d, $command, $ctx, $decisionId);

            return $d;
        }

        $decision = $this->coreDecide($command);
        $this->decisionLogger->log($decision, $command, $ctx, $decisionId);

        return $decision;
    }

    public function assertNoDrift(KaironCommand $command): void
    {
        if ($command instanceof TransitionJobCommand && $command->driftSnapshot !== null) {
            $snap = $command->driftSnapshot;
            if ($snap->kind !== 'job_status') {
                return;
            }
            $jobId = (int) ($snap->payload['job_id'] ?? 0);
            $expected = (string) ($snap->payload['status'] ?? '');
            if ($jobId <= 0 || ! $this->safeHasTable('jobs')) {
                return;
            }
            try {
                $current = DB::table('jobs')->where('id', $jobId)->value('status');
            } catch (\Throwable) {
                return;
            }
            $currentStr = $current !== null ? (string) $current : '';
            if ($currentStr !== $expected) {
                throw KaironBypassException::stateDrift(sprintf('job %d status changed (%s → %s).', $jobId, $expected, $currentStr));
            }

            return;
        }

        if ($command instanceof RecordPaymentCommand && $command->driftSnapshot !== null) {
            $snap = $command->driftSnapshot;
            if ($snap->kind !== 'invoice') {
                return;
            }
            $invoiceId = (int) ($snap->payload['invoice_id'] ?? 0);
            $token = (string) ($snap->payload['token'] ?? '');
            if ($invoiceId <= 0 || $token === '' || ! $this->safeHasTable('invoices')) {
                return;
            }
            try {
                $row = DB::table('invoices')->where('id', $invoiceId)->first();
            } catch (\Throwable) {
                return;
            }
            if ($row === null) {
                throw KaironBypassException::stateDrift(sprintf('invoice %d removed.', $invoiceId));
            }
            $arr = (array) $row;
            $fresh = KaironDriftSnapshot::invoice($invoiceId, $arr);
            $freshToken = (string) ($fresh->payload['token'] ?? '');
            if ($freshToken !== $token) {
                throw KaironBypassException::stateDrift(sprintf('invoice %d financial snapshot drift.', $invoiceId));
            }
        }
    }

    private function extractContext(KaironCommand $command): ?KaironCommandContext
    {
        return match (true) {
            $command instanceof ConversationExecuteCommand => $command->context,
            $command instanceof ConductorNormalizedGateCommand => $command->context,
            $command instanceof RecordPaymentCommand => $command->context,
            $command instanceof TransitionJobCommand => $command->context,
            default => null,
        };
    }

    private function rateLimitAllows(KaironCommand $command, ?KaironCommandContext $context): bool
    {
        $uid = $context?->userId;
        if ($uid === null || $uid <= 0) {
            return true;
        }

        $max = (int) config('kairon.rate_limit_max_attempts', 60);
        $decayMin = (int) config('kairon.rate_limit_decay_minutes', 1);
        $key = sprintf('kairon:decide:%d:%s', $uid, str_replace('\\', '_', $command::class));

        if (RateLimiter::tooManyAttempts($key, max(1, $max))) {
            return false;
        }
        RateLimiter::hit($key, max(60, $decayMin * 60));

        return true;
    }

    private function coreDecide(KaironCommand $command): KaironDecision
    {
        return match (true) {
            $command instanceof ConversationExecuteCommand => $this->decideConversation($command),
            $command instanceof ConductorNormalizedGateCommand => $this->decideConductorNormalized($command),
            $command instanceof RecordPaymentCommand => $this->approveRecordPayment($command),
            $command instanceof CreateInvoiceCommand => KaironDecision::approved(self::REASON_APPROVED_CLEAR_INTENT),
            $command instanceof CreateJobCommand => KaironDecision::approved(self::REASON_APPROVED_CLEAR_INTENT),
            $command instanceof TransitionJobCommand => $this->approveTransition($command),
            $command instanceof PersistJobAiSummaryCommand => KaironDecision::approved(self::REASON_APPROVED_CLEAR_INTENT),
            default => KaironDecision::blocked(self::REASON_BLOCK_INVALID_COMMAND),
        };
    }

    private function decideConversation(ConversationExecuteCommand $command): KaironDecision
    {
        $bridge = $command->bridgeResult;
        // bridge data.normalized is FlowConductor output; after IONA enrichment it is promoted to merged_normalized (see FlowConductorIonBridge).
        $normalizedEarly = $this->normalizedFromBridge($bridge);
        if ($this->conversationNormalizedNegationBlocksMutableIntent($bridge)) {
            return KaironDecision::blocked(self::REASON_NEGATION_INTENT_DETECTED);
        }

        if ($this->conversationNormalizedRequiresConfirmation($bridge)) {
            return KaironDecision::requiresConfirmation(self::REASON_CONFIRM_LOW_CONFIDENCE, [
                'Normalized contract requires explicit confirmation before execution.',
            ]);
        }

        $bridgeType = strtolower(trim((string) ($bridge['type'] ?? '')));
        $iona = $this->ionaFromBridge($bridge);
        $reasonCode = strtolower(trim((string) ($iona['reason_code'] ?? '')));

        if ($reasonCode === 'negation_detected') {
            return KaironDecision::blocked(self::REASON_NEGATION_INTENT_DETECTED);
        }

        if ($this->conversationBundleHasNegationFlag($bridge)) {
            return KaironDecision::blocked(self::REASON_NEGATION_INTENT_DETECTED);
        }

        if ($reasonCode === 'hedge_detected') {
            return KaironDecision::requiresConfirmation(self::REASON_CONFIRM_LOW_CONFIDENCE, [
                'Hedged utterance; please confirm before execution.',
            ]);
        }

        if (in_array($bridgeType, ['error', 'blocked'], true)) {
            return KaironDecision::blocked(self::REASON_BLOCK_INVALID_COMMAND);
        }

        $fragment = $this->resolveConversationFragment($command);
        if ($fragment === '' || $fragment === 'unknown') {
            return KaironDecision::blocked(self::REASON_BLOCK_UNKNOWN_INTENT);
        }

        $flowKey = self::FRAGMENT_TO_FLOW_KEY[$fragment] ?? null;
        if ($flowKey === null) {
            return KaironDecision::blocked(self::REASON_BLOCK_INVALID_COMMAND);
        }

        $ionaDecision = strtolower(trim((string) ($iona['decision'] ?? '')));
        if ($ionaDecision === 'warn') {
            return $this->warnPolicyDecision($reasonCode, $iona);
        }

        if (IonLinguisticGuards::detectHedge($command->rawMessage)) {
            return KaironDecision::requiresConfirmation(self::REASON_CONFIRM_LOW_CONFIDENCE, [
                'Hedged utterance; please confirm before execution.',
            ]);
        }

        $confidence = $this->conversationConfidence($bridge, $command->legacyIntent);
        if ($confidence < 0.4) {
            return KaironDecision::blocked(self::REASON_BLOCK_INVALID_COMMAND);
        }
        if ($confidence < 0.6) {
            return KaironDecision::requiresConfirmation(self::REASON_CONFIRM_LOW_CONFIDENCE);
        }

        return KaironDecision::approved(self::REASON_APPROVED_CLEAR_INTENT);
    }

    /**
     * FlowChat legacy intent label → FlowConductor contract fragment (when bridge omits normalized).
     */
    private function legacyIntentToFragment(string $legacyName): ?string
    {
        return match (strtoupper(trim($legacyName))) {
            'UPDATE_STATUS' => 'update_status',
            'PAYMENT_UPDATE' => 'payment_update',
            default => null,
        };
    }

    private function resolveConversationFragment(ConversationExecuteCommand $command): string
    {
        $normalized = $this->normalizedFromBridge($command->bridgeResult);
        $f = strtolower(trim((string) ($normalized['intent'] ?? '')));
        if ($f !== '' && $f !== 'unknown') {
            return $f;
        }

        $mapped = $this->legacyIntentToFragment((string) ($command->legacyIntent['intent'] ?? ''));

        return $mapped ?? '';
    }

    /**
     * @param  array<string, mixed>  $bridge
     * @param  array<string, mixed>  $legacyIntent
     */
    private function conversationConfidence(array $bridge, array $legacyIntent): float
    {
        $fromBridge = $this->minConfidenceFromBridge($bridge);
        $leg = $legacyIntent['confidence'] ?? null;
        $fromLegacy = is_numeric($leg) ? (float) $leg : null;
        if ($fromBridge !== null && $fromLegacy !== null) {
            return min($fromBridge, $fromLegacy);
        }
        if ($fromBridge !== null) {
            return $fromBridge;
        }
        if ($fromLegacy !== null) {
            return $fromLegacy;
        }

        $t = strtolower(trim((string) ($bridge['type'] ?? '')));

        return $t === 'execute' ? 0.85 : 0.45;
    }

    /**
     * @param  array<string, mixed>  $bridge
     */
    /**
     * @param  array<string, mixed>  $normalized
     */
    private function normalizedNegationBlocksMutableIntent(array $normalized): bool
    {
        if ($normalized === [] || empty($normalized['negation_detected'])) {
            return false;
        }
        $intent = strtolower(trim((string) ($normalized['intent'] ?? '')));

        return IonLinguisticGuards::isMutableContractIntent($intent);
    }

    /**
     * @param  array<string, mixed>  $bridge
     */
    private function conversationNormalizedNegationBlocksMutableIntent(array $bridge): bool
    {
        foreach ($this->conversationNormalizedChunks($bridge) as $n) {
            if ($this->normalizedNegationBlocksMutableIntent($n)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $bridge
     */
    private function conversationNormalizedRequiresConfirmation(array $bridge): bool
    {
        foreach ($this->conversationNormalizedChunks($bridge) as $n) {
            if (empty($n['requires_confirmation'])) {
                continue;
            }
            $intent = strtolower(trim((string) ($n['intent'] ?? '')));
            if (IonLinguisticGuards::isMutableContractIntent($intent)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Primary normalized row plus each sub-result (multi-intent bundles).
     *
     * @param  array<string, mixed>  $bridge
     * @return list<array<string, mixed>>
     */
    private function conversationNormalizedChunks(array $bridge): array
    {
        $data = $bridge['data'] ?? [];
        if (! is_array($data)) {
            return [];
        }
        $results = $data['results'] ?? [];
        if (is_array($results) && $results !== []) {
            $out = [];
            foreach ($results as $sub) {
                $nn = is_array($sub) && isset($sub['data']) && is_array($sub['data'])
                    ? ($sub['data']['normalized'] ?? [])
                    : [];
                if (is_array($nn) && $nn !== []) {
                    $out[] = $nn;
                }
            }

            return $out;
        }

        $n = $data['normalized'] ?? [];

        return (is_array($n) && $n !== []) ? [$n] : [];
    }

    private function normalizedFromBridge(array $bridge): array
    {
        $data = $bridge['data'] ?? [];
        if (! is_array($data)) {
            return [];
        }
        $n = $data['normalized'] ?? [];
        if (is_array($n) && $n !== []) {
            return $n;
        }
        $results = $data['results'] ?? [];
        if (is_array($results) && $results !== []) {
            $first = $results[0];
            $sub = $first['data']['normalized'] ?? [];

            return is_array($sub) ? $sub : [];
        }

        return [];
    }

    /**
     * @param  array<string, mixed>  $bridge
     */
    private function minConfidenceFromBridge(array $bridge): ?float
    {
        $data = $bridge['data'] ?? [];
        if (! is_array($data)) {
            return null;
        }
        $vals = [];
        $results = $data['results'] ?? [];
        if (is_array($results) && $results !== []) {
            foreach ($results as $sub) {
                $n = is_array($sub) && isset($sub['data']) && is_array($sub['data'])
                    ? ($sub['data']['normalized'] ?? [])
                    : [];
                if (is_array($n) && isset($n['confidence']) && is_numeric($n['confidence'])) {
                    $vals[] = (float) $n['confidence'];
                }
            }
        } else {
            $n = $data['normalized'] ?? [];
            if (is_array($n) && isset($n['confidence']) && is_numeric($n['confidence'])) {
                $vals[] = (float) $n['confidence'];
            }
        }

        return $vals === [] ? null : min($vals);
    }

    /**
     * @param  array<string, mixed>  $bridge
     */
    private function conversationBundleHasNegationFlag(array $bridge): bool
    {
        $data = $bridge['data'] ?? [];
        if (! is_array($data)) {
            return false;
        }
        $chunks = [];
        $results = $data['results'] ?? [];
        if (is_array($results) && $results !== []) {
            foreach ($results as $sub) {
                $n = is_array($sub) && isset($sub['data']) && is_array($sub['data'])
                    ? ($sub['data']['normalized'] ?? [])
                    : [];
                if (is_array($n) && $n !== []) {
                    $chunks[] = $n;
                }
            }
        } else {
            $n = $data['normalized'] ?? [];
            if (is_array($n) && $n !== []) {
                $chunks[] = $n;
            }
        }

        foreach ($chunks as $n) {
            if ($this->normalizedHasNegationFlag($n)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $normalized
     */
    private function normalizedHasNegationFlag(array $normalized): bool
    {
        $flags = isset($normalized['flags']) && is_array($normalized['flags'])
            ? array_values(array_map('strval', $normalized['flags']))
            : [];
        foreach ($flags as $f) {
            $fl = strtolower($f);
            if (str_contains($fl, 'negation')) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array<string, mixed>
     */
    private function ionaFromBridge(array $bridge): array
    {
        $data = $bridge['data'] ?? null;
        if (! is_array($data)) {
            return [];
        }

        return isset($data['iona']) && is_array($data['iona']) ? $data['iona'] : [];
    }

    /**
     * @param  array<string, mixed>  $iona
     */
    private function warnPolicyDecision(string $reasonCode, array $iona): KaironDecision
    {
        $policy = (array) config('kairon.warn_policy', []);
        $key = $this->normalizeWarnReasonKey($reasonCode, $iona);
        $action = isset($policy[$key]) ? strtolower((string) $policy[$key]) : 'block';

        $msg = (string) (($iona['messages'][0] ?? '') !== '' ? $iona['messages'][0] : 'IONA financial safety warning.');

        return match ($action) {
            'allow' => KaironDecision::approved(self::REASON_APPROVED_CLEAR_INTENT, [$msg]),
            'confirm' => KaironDecision::requiresConfirmation(self::REASON_CONFIRM_IONA_WARN, $msg !== '' ? [$msg] : []),
            default => KaironDecision::blocked(self::REASON_BLOCK_INVALID_COMMAND, $msg !== '' ? [$msg] : []),
        };
    }

    /**
     * @param  array<string, mixed>  $iona
     */
    private function normalizeWarnReasonKey(string $reasonCode, array $iona): string
    {
        $rc = strtolower(trim($reasonCode));
        if ($rc !== '') {
            if (str_contains($rc, 'overpayment')) {
                return 'overpayment';
            }
            if (str_contains($rc, 'low_margin') || str_contains($rc, 'margin')) {
                return 'low_margin';
            }
            if (str_contains($rc, 'loss')) {
                return str_contains($rc, 'invoice') ? 'loss_invoice' : 'loss_making_invoice';
            }

            return $rc;
        }

        $predictions = isset($iona['predictions']) && is_array($iona['predictions']) ? $iona['predictions'] : [];
        foreach ($predictions as $p) {
            $ps = strtolower((string) $p);
            if (str_contains($ps, 'overpayment')) {
                return 'overpayment';
            }
            if (str_contains($ps, 'low margin') || str_contains($ps, 'low_margin')) {
                return 'low_margin';
            }
            if (str_contains($ps, 'loss-making') || str_contains($ps, 'loss making')) {
                return 'loss_making_invoice';
            }
        }

        return 'unknown_warn';
    }

    private function decideConductorNormalized(ConductorNormalizedGateCommand $command): KaironDecision
    {
        if ($this->normalizedNegationBlocksMutableIntent($command->normalized)) {
            return KaironDecision::blocked(self::REASON_NEGATION_INTENT_DETECTED);
        }

        if (! empty($command->normalized['requires_confirmation'])
            && IonLinguisticGuards::isMutableContractIntent((string) ($command->normalized['intent'] ?? ''))) {
            return KaironDecision::requiresConfirmation(self::REASON_CONFIRM_LOW_CONFIDENCE, [
                'Normalized contract requires explicit confirmation before execution.',
            ]);
        }

        $fragment = strtolower(trim((string) ($command->normalized['intent'] ?? '')));
        if ($fragment === '' || $fragment === 'unknown') {
            return KaironDecision::blocked(self::REASON_BLOCK_UNKNOWN_INTENT);
        }

        $flowKey = self::FRAGMENT_TO_FLOW_KEY[$fragment] ?? null;
        if ($flowKey === null) {
            return KaironDecision::blocked(self::REASON_BLOCK_INVALID_COMMAND);
        }
        if ($flowKey !== $command->flowIntentKey) {
            return KaironDecision::blocked(self::REASON_BLOCK_INVALID_COMMAND);
        }

        return match ($flowKey) {
            'update_status' => $this->gateNormalizedUpdateStatus($command),
            'record_payment' => $this->gateNormalizedRecordPayment($command),
            'create_invoice' => KaironDecision::approved(self::REASON_APPROVED_CLEAR_INTENT),
        };
    }

    private function gateNormalizedUpdateStatus(ConductorNormalizedGateCommand $command): KaironDecision
    {
        $n = $command->normalized;
        $status = trim((string) ($n['status'] ?? ''));
        $jobId = (int) ($n['entities']['job_id'] ?? 0);
        if ($status === '' && $jobId <= 0) {
            return KaironDecision::blocked(self::REASON_BLOCK_INVALID_COMMAND);
        }
        if ($jobId > 0) {
            if (! $this->safeHasTable('jobs')) {
                return KaironDecision::approved(self::REASON_APPROVED_CLEAR_INTENT);
            }
            if (! $this->jobExists($jobId)) {
                return KaironDecision::approved(self::REASON_APPROVED_CLEAR_INTENT);
            }

            $t = TransitionJobCommand::flowChat('update_status_normalized', $jobId, (int) ($command->context?->userId ?? 0), $status !== '' ? $status : null);

            return $this->approveTransition($t);
        }
        if ($status !== '') {
            return KaironDecision::approved(self::REASON_APPROVED_CLEAR_INTENT);
        }

        return KaironDecision::blocked(self::REASON_BLOCK_INVALID_COMMAND);
    }

    private function gateNormalizedRecordPayment(ConductorNormalizedGateCommand $command): KaironDecision
    {
        $n = $command->normalized;
        $pay = isset($n['payment']) && is_array($n['payment']) ? $n['payment'] : [];
        $amount = $pay['amount'] ?? null;
        $hasAmount = is_numeric($amount) && (float) $amount > 0;
        $customer = trim((string) ($n['entities']['customer'] ?? ''));
        if (! $hasAmount && $customer === '') {
            return KaironDecision::blocked(self::REASON_BLOCK_INVALID_COMMAND);
        }

        return KaironDecision::approved(self::REASON_APPROVED_CLEAR_INTENT);
    }

    private function approveRecordPayment(RecordPaymentCommand $command): KaironDecision
    {
        $warnings = [];

        if ($command->action === 'record_payment') {
            $invoiceId = (int) ($command->validated['invoice_id'] ?? 0);
            $amount = isset($command->validated['amount']) ? (float) $command->validated['amount'] : 0.0;
            if ($invoiceId <= 0 || $amount <= 0) {
                return KaironDecision::blocked(self::REASON_BLOCK_INVALID_COMMAND);
            }

            if (! $this->safeHasTable('invoices')) {
                return KaironDecision::blocked(self::REASON_BLOCK_INVALID_COMMAND);
            }

            try {
                $inv = DB::table('invoices')->where('id', $invoiceId)->first();
            } catch (\Throwable) {
                return KaironDecision::blocked(self::REASON_BLOCK_INVALID_COMMAND);
            }
            if ($inv === null) {
                return KaironDecision::blocked(self::REASON_BLOCK_INVALID_COMMAND);
            }

            $row = (array) $inv;
            if ($this->safeHasColumn('invoices', 'is_deleted') && (int) ($row['is_deleted'] ?? 0) === 1) {
                return KaironDecision::blocked(self::REASON_BLOCK_INVALID_COMMAND);
            }

            $balance = (float) ($row['balance'] ?? 0);
            if ($amount > $balance + 0.009) {
                $warnings[] = 'Payment amount exceeds recorded balance.';
                $policy = (array) config('kairon.warn_policy', []);
                $action = strtolower((string) ($policy['overpayment'] ?? 'confirm'));
                $msg = 'Overpayment vs invoice balance.';
                if ($action === 'allow') {
                    return KaironDecision::approved(self::REASON_APPROVED_CLEAR_INTENT, $warnings);
                }
                if ($action === 'confirm') {
                    return KaironDecision::requiresConfirmation(self::REASON_CONFIRM_IONA_WARN, array_merge($warnings, [$msg]));
                }

                return KaironDecision::blocked(self::REASON_BLOCK_INVALID_COMMAND, array_merge($warnings, [$msg]));
            }

            $dup = $this->detectLikelyDuplicatePayment($invoiceId, $amount, $command->actorEmployeeId);
            if ($dup) {
                return KaironDecision::blocked(self::REASON_BLOCK_INVALID_COMMAND);
            }
        }

        return KaironDecision::approved(self::REASON_APPROVED_CLEAR_INTENT, $warnings);
    }

    private function detectLikelyDuplicatePayment(int $invoiceId, float $amount, int $employeeId): bool
    {
        if (! $this->safeHasTable('payments')) {
            return false;
        }

        try {
            $since = now()->subMinutes(10);
            $q = DB::table('payments')
                ->where('invoice_id', $invoiceId)
                ->whereRaw('ABS(amount - ?) < 0.009', [$amount]);

            if ($this->safeHasColumn('payments', 'created_at')) {
                $q->where('created_at', '>=', $since);
            }
            if ($this->safeHasColumn('payments', 'received_by')) {
                $q->where('received_by', $employeeId);
            }

            return $q->count() > 0;
        } catch (\Throwable) {
            return false;
        }
    }

    private function approveTransition(TransitionJobCommand $command): KaironDecision
    {
        if ($command->jobId <= 0) {
            return KaironDecision::blocked(self::REASON_BLOCK_INVALID_COMMAND);
        }

        if (! $this->jobExists($command->jobId)) {
            return KaironDecision::blocked(self::REASON_BLOCK_INVALID_COMMAND);
        }

        if ($command->toStatus !== null && $command->toStatus !== '') {
            $allowed = sst_job_allowed_statuses();
            if (! in_array($command->toStatus, $allowed, true)) {
                return KaironDecision::blocked(self::REASON_BLOCK_INVALID_COMMAND);
            }

            $currentStr = '';
            if ($command->driftSnapshot !== null && $command->driftSnapshot->kind === 'job_status') {
                $currentStr = (string) ($command->driftSnapshot->payload['status'] ?? '');
            }
            if ($currentStr === '' && $this->safeHasTable('jobs')) {
                try {
                    $current = DB::table('jobs')->where('id', $command->jobId)->value('status');
                    $currentStr = $current !== null ? (string) $current : '';
                } catch (\Throwable) {
                    $currentStr = '';
                }
            }
            if ($currentStr !== '' && ! $this->isValidStatusTransition($currentStr, $command->toStatus)) {
                return KaironDecision::blocked(self::REASON_BLOCK_INVALID_COMMAND);
            }
        }

        return KaironDecision::approved(self::REASON_APPROVED_CLEAR_INTENT);
    }

    private function jobExists(int $jobId): bool
    {
        if (! $this->safeHasTable('jobs')) {
            return false;
        }

        try {
            return DB::table('jobs')->where('id', $jobId)->exists();
        } catch (\Throwable) {
            return false;
        }
    }

    private function safeHasTable(string $table): bool
    {
        try {
            return Schema::hasTable($table);
        } catch (\Throwable) {
            return false;
        }
    }

    private function safeHasColumn(string $table, string $column): bool
    {
        try {
            return Schema::hasColumn($table, $column);
        } catch (\Throwable) {
            return false;
        }
    }

    private function isValidStatusTransition(string $from, string $to): bool
    {
        if ($from === $to) {
            return true;
        }

        $workflow = sst_job_status_workflow();
        $iFrom = array_search($from, $workflow, true);
        $iTo = array_search($to, $workflow, true);
        if ($iFrom === false || $iTo === false) {
            return true;
        }

        if ($iTo > $iFrom + 1) {
            return false;
        }

        return true;
    }
}
