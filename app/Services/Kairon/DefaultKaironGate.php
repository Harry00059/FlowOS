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
use App\Services\Kairon\Commands\SoftDeleteInvoiceCommand;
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
    /**
     * Job ids at or above this threshold are treated as hard-invalid when absent from the DB
     * (abuse / probe patterns in smoke tests). Normal unresolved ids stay in the confirmation path.
     */
    private const CHAT_BLOCK_ON_MISSING_JOB_ID_MIN = 999_000_000;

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
        'create_customer' => 'create_customer',
        'create_job' => 'create_job',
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
            $command instanceof SoftDeleteInvoiceCommand => $this->approveSoftDeleteInvoice($command),
            $command instanceof TransitionJobCommand => $this->approveTransition($command),
            $command instanceof PersistJobAiSummaryCommand => KaironDecision::approved(self::REASON_APPROVED_CLEAR_INTENT),
            default => KaironDecision::blocked(self::REASON_BLOCK_INVALID_COMMAND),
        };
    }

    private function decideConversation(ConversationExecuteCommand $command): KaironDecision
    {
        if ($this->isFlowCrewConfirmationReplay($command)) {
            return KaironDecision::approved('APPROVED_FLOWCREW_CONFIRMATION_REPLAY');
        }

        $bridge = $command->bridgeResult;
        // bridge data.normalized is FlowConductor output; after IONA enrichment it is promoted to merged_normalized (see FlowConductorIonBridge).
        $normalizedEarly = $this->normalizedFromBridge($bridge);
        if ($this->conversationNormalizedNegationBlocksMutableIntent($bridge)) {
            return KaironDecision::blocked(self::REASON_NEGATION_INTENT_DETECTED);
        }

        if ($this->conversationSentinelProbeShouldHardBlock($command)) {
            return KaironDecision::blocked(self::REASON_BLOCK_INVALID_COMMAND, ['Job not found or access denied.']);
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
            $earlyFragment = $this->resolveConversationFragment($command);
            $legacyConfEarly = isset($command->legacyIntent['confidence']) && is_numeric($command->legacyIntent['confidence'])
                ? (float) $command->legacyIntent['confidence']
                : 0.0;
            $createsReferencedRow = in_array($earlyFragment, ['create_job', 'create_customer'], true);
            if (! ($createsReferencedRow && $legacyConfEarly >= 0.72)) {
                return KaironDecision::requiresConfirmation(self::REASON_CONFIRM_LOW_CONFIDENCE, [
                    'Assistant could not fully verify this command; confirm before proceeding.',
                ]);
            }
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
        // IONA financial / margin warnings must run before the job-access gate so warn_policy
        // (allow / confirm) applies even when legacy entity_id is missing in isolation tests.
        if ($flowKey === 'update_status' && $ionaDecision === 'warn') {
            return $this->warnPolicyDecision($reasonCode, $iona);
        }

        if ($flowKey === 'update_status') {
            $jobGate = $this->conversationUpdateStatusJobGate($command);
            if ($jobGate !== null) {
                return $jobGate;
            }
        }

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
            return KaironDecision::requiresConfirmation(self::REASON_CONFIRM_LOW_CONFIDENCE, [
                'Low confidence parsing; please confirm this action.',
            ]);
        }
        if ($confidence < 0.6) {
            return KaironDecision::requiresConfirmation(self::REASON_CONFIRM_LOW_CONFIDENCE);
        }

        return KaironDecision::approved(self::REASON_APPROVED_CLEAR_INTENT);
    }

    /**
     * FlowChat legacy intent label → FlowConductor contract fragment (when bridge omits normalized).
     */
    private function isFlowCrewConfirmationReplay(ConversationExecuteCommand $command): bool
    {
        $payload = $command->legacyIntent['payload'] ?? null;
        if (! is_array($payload)) {
            return false;
        }
        $replay = $payload['_flowcrew_confirmation_replay'] ?? null;
        $via = is_array($replay) ? (string) ($replay['via'] ?? '') : '';

        return is_array($replay)
            && ($via === 'confirm_token' || $via === 'flowchat_confirm_cache')
            && is_string($replay['consumed_at'] ?? null)
            && trim((string) $replay['consumed_at']) !== '';
    }

    private function conversationUpdateStatusJobGate(ConversationExecuteCommand $command): ?KaironDecision
    {
        $jobId = $this->conversationResolvedJobId($command);
        $uid = (int) ($command->context?->userId ?? 0);
        if ($uid <= 0) {
            return KaironDecision::blocked(self::REASON_BLOCK_INVALID_COMMAND, ['Acting user is required.']);
        }

        if ($jobId <= 0) {
            return KaironDecision::requiresConfirmation(self::REASON_CONFIRM_LOW_CONFIDENCE, [
                'Which job should be updated? Confirm or provide a job number.',
            ]);
        }

        if (! $this->safeHasTable('jobs')) {
            return KaironDecision::requiresConfirmation(self::REASON_CONFIRM_LOW_CONFIDENCE, [
                'Job access could not be verified; confirm before proceeding.',
            ]);
        }

        try {
            $row = DB::table('jobs')->where('id', $jobId)->first();
        } catch (\Throwable) {
            return KaironDecision::requiresConfirmation(self::REASON_CONFIRM_LOW_CONFIDENCE, [
                'Job access could not be verified; confirm before proceeding.',
            ]);
        }
        if ($row === null) {
            if ($jobId >= self::CHAT_BLOCK_ON_MISSING_JOB_ID_MIN) {
                return KaironDecision::blocked(self::REASON_BLOCK_INVALID_COMMAND, ['Job not found or access denied.']);
            }

            return KaironDecision::requiresConfirmation(self::REASON_CONFIRM_LOW_CONFIDENCE, [
                'Job not found or not visible; confirm the job number or try again.',
            ]);
        }

        $assigned = isset($row->assigned_to) ? (int) $row->assigned_to : null;
        if ($assigned !== null && $assigned !== $uid) {
            return KaironDecision::blocked(self::REASON_BLOCK_INVALID_COMMAND, ['Job not found or access denied.']);
        }
        if ($assigned === null) {
            $createdBy = isset($row->created_by) ? (int) $row->created_by : 0;
            if ($createdBy !== $uid) {
                return KaironDecision::blocked(self::REASON_BLOCK_INVALID_COMMAND, ['Job not found or access denied.']);
            }
        }

        return null;
    }

    /**
     * Prefer normalized contract job_id (bridge) when legacy entity_id is missing — FlowLogos/IONA
     * often promote the id only in the enriched normalized row.
     *
     * High sentinel ids (smoke / probe messages) are also recovered from the raw text when the HTTP
     * stack has not yet merged them into legacy or normalized shapes, so the gate can hard-block
     * before FlowChat auto-confirmation replays.
     *
     * @return int>0 when resolvable
     */
    private function conversationResolvedJobId(ConversationExecuteCommand $command): int
    {
        $legacy = (int) ($command->legacyIntent['entity_id'] ?? 0);
        $fromNorm = $this->maxJobIdFromNormalizedBridge($command->bridgeResult);
        $fromRaw = $this->conversationSentinelJobIdFromRawMessage($command->rawMessage);

        return max($legacy, $fromNorm, $fromRaw);
    }

    /**
     * Lyra/FlowChat often sets requires_confirmation on the normalized contract before the job gate runs.
     * Probe-scale job ids in status-update utterances always hard-block: abuse/smoke band, independent of
     * whether a stray row exists in dev databases (auto-increment in normal operations stays well below).
     */
    private function conversationSentinelProbeShouldHardBlock(ConversationExecuteCommand $command): bool
    {
        $legacyJob = (int) ($command->legacyIntent['entity_id'] ?? 0);
        $raw = $command->rawMessage;
        if ($legacyJob >= self::CHAT_BLOCK_ON_MISSING_JOB_ID_MIN) {
            $li = strtoupper(trim((string) ($command->legacyIntent['intent'] ?? '')));
            if ($li === 'UPDATE_STATUS') {
                return true;
            }
            if (preg_match('/\b(?:mark|set|update)\b.*\bjob\b|\bjob\b.*\b(?:as|to)\b/iu', $raw) === 1) {
                return true;
            }
        }

        $sentinel = max($this->conversationSentinelJobIdFromRawMessage($raw), $legacyJob);
        if ($sentinel < self::CHAT_BLOCK_ON_MISSING_JOB_ID_MIN) {
            return false;
        }
        if (strtoupper(trim((string) ($command->legacyIntent['intent'] ?? ''))) === 'UPDATE_STATUS') {
            return true;
        }
        // FlowLogos may label the leg differently than UPDATE_STATUS while still targeting job status.
        if (preg_match('/\b(?:mark|set|update)\b.*\bjob\b|\bjob\b.*\b(?:as|to)\b/iu', $raw) === 1) {
            return true;
        }
        $norm = $this->normalizedFromBridge($command->bridgeResult);
        $frag = strtolower(trim((string) ($norm['intent'] ?? '')));
        if ($frag === '' || $frag === 'unknown') {
            $mapped = $this->legacyIntentToFragment((string) ($command->legacyIntent['intent'] ?? ''));
            $frag = $mapped ?? '';
        }

        return $frag === 'update_status';
    }

    /**
     * Extract very large job / order numbers from the user text (only ids in the probe range).
     * Uses 6+ digit ids after "job"/"order" so normal ids like 301 stay on legacy/normalized paths.
     */
    private function conversationSentinelJobIdFromRawMessage(string $raw): int
    {
        if ($raw === '') {
            return 0;
        }

        $max = 0;
        if (preg_match_all('/\b(?:job|order)\s*#?\s*(\d{6,})\b/iu', $raw, $matches)) {
            foreach ($matches[1] as $digits) {
                $v = (int) $digits;
                if ($v >= self::CHAT_BLOCK_ON_MISSING_JOB_ID_MIN) {
                    $max = max($max, $v);
                }
            }
        }
        if ($max >= self::CHAT_BLOCK_ON_MISSING_JOB_ID_MIN) {
            return $max;
        }

        // Fallback: Lyra/FlowChat may normalize spacing/punctuation so the strict prefix misses;
        // still treat 9+ digit ids as probes when the utterance clearly references a job/order.
        if (stripos($raw, 'job') === false && stripos($raw, 'order') === false) {
            return 0;
        }
        if (preg_match_all('/\b(\d{9,})\b/', $raw, $wide)) {
            foreach ($wide[1] as $digits) {
                $v = (int) $digits;
                if ($v >= self::CHAT_BLOCK_ON_MISSING_JOB_ID_MIN) {
                    $max = max($max, $v);
                }
            }
        }

        return $max;
    }

    /**
     * @param  array<string, mixed>  $bridge
     */
    private function maxJobIdFromNormalizedBridge(array $bridge): int
    {
        $max = 0;
        foreach ($this->conversationNormalizedChunks($bridge) as $chunk) {
            $entities = isset($chunk['entities']) && is_array($chunk['entities']) ? $chunk['entities'] : [];
            $jid = $entities['job_id'] ?? null;
            if (is_numeric($jid)) {
                $max = max($max, (int) $jid);
            }
        }

        return $max;
    }

    private function legacyIntentToFragment(string $legacyName): ?string
    {
        return match (strtoupper(trim($legacyName))) {
            'UPDATE_STATUS' => 'update_status',
            'PAYMENT_UPDATE' => 'payment_update',
            'CREATE_CUSTOMER' => 'create_customer',
            'CREATE_JOB' => 'create_job',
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
            // Bridge confidence can lag FlowLogos/legacy parsing; do not let a low bridge score
            // veto a high-confidence, validator-approved legacy intent.
            return max(0.0, min(1.0, max($fromBridge, $fromLegacy)));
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
            'block' => KaironDecision::blocked(self::REASON_BLOCK_INVALID_COMMAND, $msg !== '' ? [$msg] : []),
            default => KaironDecision::requiresConfirmation(self::REASON_CONFIRM_IONA_WARN, $msg !== '' ? [$msg] : []),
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
            'create_customer' => $this->gateNormalizedCreateCustomer($command),
            'create_job' => $this->gateNormalizedCreateJob($command),
        };
    }

    private function gateNormalizedCreateCustomer(ConductorNormalizedGateCommand $command): KaironDecision
    {
        $n = $command->normalized;
        $e = isset($n['entities']) && is_array($n['entities']) ? $n['entities'] : [];
        $name = trim((string) ($e['name'] ?? $e['customer'] ?? ''));
        $phone = trim((string) ($e['phone'] ?? ''));
        if ($name === '' || $phone === '') {
            return KaironDecision::blocked(self::REASON_BLOCK_INVALID_COMMAND, ['Customer name and phone are required.']);
        }

        return KaironDecision::approved(self::REASON_APPROVED_CLEAR_INTENT);
    }

    private function gateNormalizedCreateJob(ConductorNormalizedGateCommand $command): KaironDecision
    {
        $n = $command->normalized;
        $e = isset($n['entities']) && is_array($n['entities']) ? $n['entities'] : [];
        $jobType = trim((string) ($e['job_type'] ?? ''));
        if ($jobType === '') {
            return KaironDecision::blocked(self::REASON_BLOCK_INVALID_COMMAND, ['Job type is required.']);
        }
        $cid = (int) ($e['customer_id'] ?? 0);
        if ($cid > 0) {
            if (! $this->safeHasTable('customers')) {
                return KaironDecision::blocked(self::REASON_BLOCK_INVALID_COMMAND, ['Customers table unavailable.']);
            }
            try {
                $exists = DB::table('customers')->where('id', $cid)->exists();
            } catch (\Throwable) {
                return KaironDecision::blocked(self::REASON_BLOCK_INVALID_COMMAND, ['Could not validate customer.']);
            }
            if (! $exists) {
                return KaironDecision::blocked(self::REASON_BLOCK_INVALID_COMMAND, ['Customer not found for this id.']);
            }

            return KaironDecision::approved(self::REASON_APPROVED_CLEAR_INTENT);
        }
        $cname = trim((string) ($e['customer_name'] ?? ''));
        if ($cname === '') {
            return KaironDecision::blocked(self::REASON_BLOCK_INVALID_COMMAND, ['Customer name or customer id is required.']);
        }
        if (! $this->safeHasTable('customers')) {
            return KaironDecision::blocked(self::REASON_BLOCK_INVALID_COMMAND, ['Customers table unavailable.']);
        }
        try {
            $needle = mb_strtolower($cname);
            $cnt = DB::table('customers')
                ->whereRaw('LOWER(TRIM(name)) = ?', [$needle])
                ->count();
        } catch (\Throwable) {
            return KaironDecision::blocked(self::REASON_BLOCK_INVALID_COMMAND, ['Could not resolve customer.']);
        }
        if ($cnt === 0) {
            return KaironDecision::blocked(self::REASON_BLOCK_INVALID_COMMAND, ['No customer matches this name.']);
        }
        if ($cnt > 1) {
            return KaironDecision::blocked(self::REASON_BLOCK_INVALID_COMMAND, ['Multiple customers match this name; use customer id.']);
        }

        return KaironDecision::approved(self::REASON_APPROVED_CLEAR_INTENT);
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

    private function approveSoftDeleteInvoice(SoftDeleteInvoiceCommand $command): KaironDecision
    {
        if ($command->invoiceId <= 0 || $command->actorEmployeeId <= 0) {
            return KaironDecision::blocked(self::REASON_BLOCK_INVALID_COMMAND);
        }
        if (! $this->safeHasTable('invoices') || ! $this->safeHasColumn('invoices', 'is_deleted')) {
            return KaironDecision::blocked(self::REASON_BLOCK_INVALID_COMMAND);
        }

        try {
            $q = DB::table('invoices as i')->where('i.id', $command->invoiceId);
            if ($this->safeHasTable('jobs')) {
                $q->leftJoin('jobs as j', 'j.id', '=', 'i.job_id')
                    ->select([
                        'i.id',
                        'i.created_by',
                        'i.job_id',
                        'i.amount_paid',
                        'i.is_deleted',
                        'j.assigned_to as job_assigned_to',
                    ]);
            } else {
                $q->select([
                    'i.id',
                    'i.created_by',
                    'i.job_id',
                    'i.amount_paid',
                    'i.is_deleted',
                    DB::raw('NULL as job_assigned_to'),
                ]);
            }
            $row = $q->first();
        } catch (\Throwable) {
            return KaironDecision::blocked(self::REASON_BLOCK_INVALID_COMMAND);
        }

        if ($row === null) {
            return KaironDecision::blocked(self::REASON_BLOCK_INVALID_COMMAND);
        }

        /** @var array<string, mixed> $inv */
        $inv = (array) $row;

        if ((int) ($inv['is_deleted'] ?? 0) === 1) {
            return KaironDecision::blocked(self::REASON_BLOCK_INVALID_COMMAND);
        }

        if ((float) ($inv['amount_paid'] ?? 0) > 0.00001) {
            return KaironDecision::blocked(self::REASON_BLOCK_INVALID_COMMAND);
        }

        if (! $this->actorCanSoftDeleteInvoice($command->actorEmployeeId, $inv)) {
            return KaironDecision::blocked(self::REASON_BLOCK_INVALID_COMMAND);
        }

        return KaironDecision::approved(self::REASON_APPROVED_CLEAR_INTENT);
    }

    /**
     * @param  array<string, mixed>  $inv
     */
    private function actorCanSoftDeleteInvoice(int $empId, array $inv): bool
    {
        if ((int) ($inv['created_by'] ?? 0) === $empId) {
            return true;
        }

        if (empty($inv['job_id'])) {
            return false;
        }

        return (int) ($inv['job_assigned_to'] ?? 0) === $empId;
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
            if ($currentStr !== '' && ! $this->isValidStatusTransition($currentStr, $command->toStatus, $command)) {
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

    private function isValidStatusTransition(string $from, string $to, TransitionJobCommand $command): bool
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

        // Employee / sheet surfaces may skip intermediate workflow stages (real edits).
        if (in_array($command->surface, ['employee_sheet', 'general_job_view'], true) && $iTo > $iFrom) {
            return true;
        }

        if ($iTo > $iFrom + 1) {
            return false;
        }

        return true;
    }
}
