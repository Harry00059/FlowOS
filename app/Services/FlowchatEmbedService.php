<?php

declare(strict_types=1);

namespace App\Services;

use App\DTOs\Flow\FlowIntentResult;
use App\Jobs\DispatchFlowchatLegacyPushJob;
use App\Models\Employee;
use App\Services\Flow\FlowIntentRecorder;
use App\Services\Flow\FlowIntentService;
use App\Services\Flow\FlowIntentSuggestionCooldown;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Job-thread FlowChat embed: messages + optional legacy push hook.
 */
final class FlowchatEmbedService
{
    public function __construct(
        private readonly CpJobViewService $cp,
        private readonly GeneralJobViewService $general,
        private readonly FlowIntentService $flowIntentService,
        private readonly FlowIntentRecorder $flowIntentRecorder,
        private readonly FlowIntentSuggestionCooldown $flowIntentSuggestionCooldown,
    ) {}

    public function userCanAccessThread(Employee $user, int $threadId): bool
    {
        $job = $this->resolveThreadJob($threadId);

        return $job !== null && $this->userCanViewJob($job, $user);
    }

    public function resolveThreadJob(int $threadId): ?object
    {
        if (! Schema::hasTable('flowchat_threads')) {
            return null;
        }

        $thread = Cache::remember("flowchat:thread:{$threadId}", now()->addMinutes(5), fn () => DB::table('flowchat_threads')->where('id', $threadId)->first());
        if ($thread === null) {
            return null;
        }

        $jobId = (int) ($thread->job_id ?? 0);

        return $jobId > 0 ? $this->cp->loadJob($jobId) : null;
    }

    private function userCanViewJob(object $job, Employee $user): bool
    {
        if ($this->cp->isCpJob($job)) {
            return $this->cp->userCanView($job, $user);
        }

        return $this->general->userCanView($job, $user);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getMessages(int $threadId, int $limit): array
    {
        if (! Schema::hasTable('flowchat_messages')) {
            return [];
        }

        $limit = max(1, min(100, $limit));

        $select = ['m.id', 'm.sender_id', 'm.sender_role', 'm.message_type', 'm.content', 'm.created_at', 'e.name as sender_name'];
        if (Schema::hasColumn('flowchat_messages', 'thread_id')) {
            array_unshift($select, 'm.thread_id');
        }

        $rows = Cache::remember(
            "flowchat:thread:{$threadId}:messages:{$limit}",
            now()->addSeconds(20),
            fn () => DB::table('flowchat_messages as m')
                ->leftJoin('employees as e', 'e.id', '=', 'm.sender_id')
                ->where('m.thread_id', $threadId)
                ->orderByDesc('m.id')
                ->limit($limit)
                ->select($select)
                ->get()
                ->reverse()
                ->values()
        );

        $out = [];
        foreach ($rows as $row) {
            $one = $this->formatMessageRow($row);
            $one['thread_id'] = $threadId;

            $out[] = $one;
        }

        return $out;
    }

    /**
     * @return array<string, mixed>|null error message or null on success
     */
    public function sendMessage(int $threadId, Employee $user, string $text): ?string
    {
        $r = $this->sendMessageWithFlowAnalysis($threadId, $user, $text);

        return $r['error'];
    }

    /**
     * @return array{error: ?string, message_id: ?int, flow: ?array<string, mixed>}
     */
    public function sendMessageWithFlowAnalysis(int $threadId, Employee $user, string $text): array
    {
        if (! Schema::hasTable('flowchat_messages')) {
            return ['error' => 'FlowChat messages are not available.', 'message_id' => null, 'flow' => null];
        }

        $text = trim($text);
        if ($text === '') {
            return ['error' => 'Message is empty.', 'message_id' => null, 'flow' => null];
        }

        if (strlen($text) > 8000) {
            return ['error' => 'Message is too long.', 'message_id' => null, 'flow' => null];
        }

        $insert = [];
        if (Schema::hasColumn('flowchat_messages', 'thread_id')) {
            $insert['thread_id'] = $threadId;
        }
        if (Schema::hasColumn('flowchat_messages', 'sender_id')) {
            $insert['sender_id'] = (int) $user->id;
        }
        if (Schema::hasColumn('flowchat_messages', 'sender_role')) {
            $insert['sender_role'] = strtolower(trim((string) ($user->role ?? 'employee')));
        }
        if (Schema::hasColumn('flowchat_messages', 'message_type')) {
            $insert['message_type'] = 'user';
        }
        if (Schema::hasColumn('flowchat_messages', 'content')) {
            $insert['content'] = $text;
        }
        foreach (['file_path', 'file_name', 'file_size'] as $nullCol) {
            if (Schema::hasColumn('flowchat_messages', $nullCol)) {
                $insert[$nullCol] = null;
            }
        }
        if (Schema::hasColumn('flowchat_messages', 'created_at')) {
            $insert['created_at'] = now();
        }
        if (Schema::hasColumn('flowchat_messages', 'updated_at')) {
            $insert['updated_at'] = now();
        }

        if ($insert === []) {
            return ['error' => 'FlowChat schema is incompatible.', 'message_id' => null, 'flow' => null];
        }

        try {
            $id = (int) DB::table('flowchat_messages')->insertGetId($insert);
        } catch (\Throwable $e) {
            report($e);

            return ['error' => 'Could not send message.', 'message_id' => null, 'flow' => null];
        }

        Cache::forget("flowchat:thread:{$threadId}:messages:30");
        Cache::forget("flowchat:thread:{$threadId}:messages:50");
        DispatchFlowchatLegacyPushJob::dispatch($threadId, $text, (int) $user->id);

        $flowPayload = $this->analyzeFlowIntentsForMessage($threadId, $user, $text, $id);

        return ['error' => null, 'message_id' => $id, 'flow' => $flowPayload];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function analyzeFlowIntentsForMessage(int $threadId, Employee $user, string $text, int $messageId): ?array
    {
        $threadRow = null;
        if (Schema::hasTable('flowchat_threads')) {
            $threadRow = DB::table('flowchat_threads')->where('id', $threadId)->first();
        }

        $jobId = $threadRow !== null ? (int) ($threadRow->job_id ?? 0) : 0;
        $customerId = null;
        if ($threadRow !== null && property_exists($threadRow, 'customer_id') && $threadRow->customer_id !== null) {
            $customerId = (int) $threadRow->customer_id;
        }
        if (($customerId === null || $customerId === 0) && $jobId > 0) {
            $job = $this->cp->loadJob($jobId);
            if ($job !== null && isset($job->customer_id)) {
                $customerId = (int) $job->customer_id;
            }
        }

        $flowContext = [
            'thread_id' => $threadId,
            'job_id' => $jobId > 0 ? $jobId : null,
            'user_id' => (int) $user->id,
        ];

        $pack = $this->flowIntentService->processWithNormalizedContract($text, $flowContext);
        $flowResult = $pack['flow_intent'];

        if ($flowResult->overallConfidence >= 0.6 && $flowResult->intents !== []) {
            $this->flowIntentRecorder->syncFromResult($messageId, $threadId, $jobId > 0 ? $jobId : null, $flowResult);
        }

        return $this->buildFlowFollowUpPayload($flowResult, $messageId, $threadId, $jobId, $user, $flowContext, $pack, $text);
    }

    /**
     * @param  array{thread_id: int, job_id: int|null, user_id: int}  $flowContext
     * @param  array{flow_intent: FlowIntentResult, parser_raw: array<string, mixed>, normalized: array<string, mixed>}  $pack
     * @return array<string, mixed>|null
     */
    private function buildFlowFollowUpPayload(
        FlowIntentResult $flowResult,
        int $messageId,
        int $threadId,
        int $jobId,
        Employee $user,
        array $flowContext,
        array $pack,
        string $rawUserText,
    ): ?array {
        $tier = $flowResult->tier();
        if ($tier === 'ignore') {
            return $this->enrichPayloadWithFlowCalc([
                'tier' => 'ignore',
                'parser_raw' => $pack['parser_raw'],
                'normalized' => $pack['normalized'],
            ], $pack, $jobId);
        }

        if ($tier === 'suggest') {
            if ($this->flowIntentSuggestionCooldown->shouldSuppress($threadId, $flowResult->intents)) {
                return $this->enrichPayloadWithFlowCalc([
                    'tier' => 'suggest',
                    'suggestions' => [],
                    'structured_suggestions' => [],
                    'overall_confidence' => $flowResult->overallConfidence,
                    'suggestions_suppressed' => true,
                    'suggestions_suppress_reason' => 'cooldown',
                    'parser_raw' => $pack['parser_raw'],
                    'normalized' => $pack['normalized'],
                ], $pack, $jobId);
            }
            $this->flowIntentSuggestionCooldown->recordShown($threadId, $flowResult->intents);

            return $this->enrichPayloadWithFlowCalc([
                'tier' => 'suggest',
                'suggestions' => $flowResult->suggestions(),
                'structured_suggestions' => $flowResult->structuredSuggestions(),
                'overall_confidence' => $flowResult->overallConfidence,
                'parser_raw' => $pack['parser_raw'],
                'normalized' => $pack['normalized'],
            ], $pack, $jobId);
        }

        $mut = $flowResult->mutatingIntents();
        $mut = $this->flowIntentService->enrichIntentsWithContext($mut, $flowContext);
        if ($mut === []) {
            return null;
        }

        $bundle = $this->flowIntentService->normalizeBundle($mut, $flowContext);
        $encoded = json_encode($bundle, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $hash = hash('sha256', $encoded);
        $token = bin2hex(random_bytes(16));

        Cache::put(sprintf('flowchat:intent_bundle:%d:%s', (int) $user->id, $token), [
            'user_id' => (int) $user->id,
            'message_id' => $messageId,
            'thread_id' => $threadId,
            'job_id' => $jobId,
            'bundle' => $bundle,
            'payload_hash' => $hash,
            'context' => $flowContext,
            'parser_raw' => $pack['parser_raw'],
            'normalized' => $pack['normalized'],
            'user_message' => $rawUserText,
        ], now()->addMinutes(15));

        return $this->enrichPayloadWithFlowCalc([
            'tier' => 'confirm',
            'confirm_token' => $token,
            'message_id' => $messageId,
            'thread_id' => $threadId,
            'suggestions' => $flowResult->suggestions(),
            'structured_suggestions' => $flowResult->structuredSuggestions(),
            'intents_preview' => array_map(static fn (array $i): string => (string) ($i['type'] ?? ''), $mut),
            'overall_confidence' => $flowResult->overallConfidence,
            'parser_raw' => $pack['parser_raw'],
            'normalized' => $pack['normalized'],
        ], $pack, $jobId);
    }

    /**
     * Advisory FlowCalc block: never blocks chat; omitted when irrelevant.
     *
     * @param  array<string, mixed>  $payload
     * @param  array{flow_intent?: FlowIntentResult, parser_raw: array<string, mixed>, normalized: array<string, mixed>}  $pack
     * @return array<string, mixed>
     */
    private function enrichPayloadWithFlowCalc(array $payload, array $pack, int $jobId): array
    {
        try {
            $block = $this->computeFlowCalcAdvisoryBlock($pack, $jobId);
            if ($block !== null) {
                $payload['flow_calc'] = $block;
            }
        } catch (\Throwable $e) {
            report($e);
        }

        return $payload;
    }

    /**
     * @param  array{parser_raw: array<string, mixed>, normalized?: array<string, mixed>}  $pack
     * @return array{reconciliation: array<string, mixed>, status: string, confidence: string, line_source: string}|null
     */
    private function computeFlowCalcAdvisoryBlock(array $pack, int $jobId): ?array
    {
        $parserRaw = isset($pack['parser_raw']) && is_array($pack['parser_raw']) ? $pack['parser_raw'] : [];
        $extracted = $this->flowIntentService->extractFlowCalcNumerics($parserRaw);
        $hasPayment = $extracted['payment_amount'] !== null && $extracted['payment_amount'] > 0;
        $hasQtyHints = $extracted['quantities'] !== [];
        $dbLines = $jobId > 0 ? $this->loadLatestJobInvoiceLineItems($jobId) : [];
        $hasDbLines = $dbLines !== [];

        $defaultMargin = max(0.0, min(100.0, (float) config('flowchat.flow_calc.default_target_margin_pct', 20)));

        /** @var list<array{name: string, qty: float, vendor_price: float}> $lineItems */
        $lineItems = [];
        $lineSource = '';
        if ($hasDbLines) {
            $lineItems = $dbLines;
            $lineSource = 'db';
        } elseif ($hasPayment) {
            $lineItems = $this->buildParserFallbackLineItems($extracted['payment_amount'], $extracted['quantities'], $defaultMargin);
            $lineSource = 'parser';
        }

        $explicitFinancialSignals = $hasPayment || $hasQtyHints || $hasDbLines;

        if ($lineItems === []) {
            if ($hasQtyHints && ! $hasDbLines && ! $hasPayment) {
                $reconciliationOnly = $this->flowIntentService->buildFlowCalcReconciliation($parserRaw, [], $defaultMargin, null, 'simple');

                return [
                    'reconciliation' => $reconciliationOnly,
                    'status' => 'matched',
                    'confidence' => 'low',
                    'line_source' => 'none',
                ];
            }

            return null;
        }

        $cameraCountOverride = null;
        if ($lineSource === 'parser' && $extracted['camera_tokens'] !== [] && $extracted['quantities'] !== []) {
            $c = max(0, (int) round($extracted['quantities'][0]));
            $cameraCountOverride = $c > 0 ? $c : null;
        }

        $reconciliation = $this->flowIntentService->buildFlowCalcReconciliation(
            $parserRaw,
            $lineItems,
            $defaultMargin,
            $cameraCountOverride,
            'simple'
        );

        $diff = $reconciliation['difference'];
        $hasMismatch = $diff !== null && abs((float) $diff) >= 0.01;

        if (! $hasMismatch && ! $explicitFinancialSignals) {
            return null;
        }

        $status = $hasMismatch ? 'mismatch' : 'matched';
        $confidence = match (true) {
            $lineSource === 'db' => $hasPayment ? 'high' : 'medium',
            $hasQtyHints && $hasPayment => 'medium',
            default => 'low',
        };

        return [
            'reconciliation' => $reconciliation,
            'status' => $status,
            'confidence' => $confidence,
            'line_source' => $lineSource,
        ];
    }

    /**
     * @return list<array{name: string, qty: float, vendor_price: float}>
     */
    private function loadLatestJobInvoiceLineItems(int $jobId): array
    {
        if ($jobId <= 0 || ! Schema::hasTable('invoices') || ! Schema::hasTable('invoice_items')) {
            return [];
        }
        if (! Schema::hasColumn('invoices', 'job_id')) {
            return [];
        }

        try {
            $q = DB::table('invoices')->where('job_id', $jobId)->orderByDesc('id');
            if (Schema::hasColumn('invoices', 'deleted_at')) {
                $q->whereNull('deleted_at');
            }
            $inv = $q->first();
        } catch (\Throwable) {
            return [];
        }

        if ($inv === null) {
            return [];
        }

        $invoiceId = (int) ($inv->id ?? 0);
        if ($invoiceId <= 0) {
            return [];
        }

        $select = ['item_name', 'qty', 'vendor_price', 'total'];
        try {
            $rows = DB::table('invoice_items')->where('invoice_id', $invoiceId)->orderBy('id')->get($select);
        } catch (\Throwable) {
            return [];
        }

        $items = [];
        foreach ($rows as $r) {
            /** @var object{item_name?: mixed, qty?: mixed, vendor_price?: mixed, total?: mixed} $r */
            $arr = (array) $r;
            $name = trim((string) ($arr['item_name'] ?? ''));
            $qty = (float) ($arr['qty'] ?? 0);
            $vp = $arr['vendor_price'] ?? null;
            $vpu = is_numeric($vp) ? (float) $vp : 0.0;
            if ($vpu <= 0 && isset($arr['total']) && is_numeric($arr['total']) && $qty > 0) {
                $vpu = round((float) $arr['total'] / $qty, 4);
            }
            if ($name === '' || $qty <= 0 || $vpu <= 0) {
                continue;
            }
            $items[] = ['name' => $name, 'qty' => $qty, 'vendor_price' => $vpu];
        }

        return $items;
    }

    /**
     * Infer vendor-side lines from chat: stated total is treated as post-margin customer total for a simple quote.
     *
     * @param  list<float>  $quantityHints
     * @return list<array{name: string, qty: float, vendor_price: float}>
     */
    private function buildParserFallbackLineItems(?float $paymentAmount, array $quantityHints, float $profitPercent): array
    {
        if ($paymentAmount === null || $paymentAmount <= 0) {
            return [];
        }

        $p = max(0.0, min(100.0, $profitPercent));
        $vendorSideTotal = round($paymentAmount / (1 + $p / 100), 2);

        if ($quantityHints === []) {
            return [
                ['name' => 'Chat reference', 'qty' => 1.0, 'vendor_price' => $vendorSideTotal],
            ];
        }

        $sumQty = 0.0;
        foreach ($quantityHints as $h) {
            $sumQty += max(0.0, (float) $h);
        }
        if ($sumQty <= 0) {
            return [
                ['name' => 'Chat reference', 'qty' => 1.0, 'vendor_price' => $vendorSideTotal],
            ];
        }

        $lines = [];
        foreach ($quantityHints as $i => $h) {
            $q = max(0.01, (float) $h);
            $share = $q / $sumQty;
            $lineVendor = round($vendorSideTotal * $share, 2);
            $vpu = round($lineVendor / $q, 4);
            $lines[] = [
                'name' => 'Parsed quantity line '.($i + 1),
                'qty' => $q,
                'vendor_price' => $vpu,
            ];
        }

        $sumVendor = 0.0;
        foreach ($lines as $ln) {
            $sumVendor += $ln['qty'] * $ln['vendor_price'];
        }
        $drift = round($vendorSideTotal - $sumVendor, 2);
        if ($drift !== 0.0 && $lines !== []) {
            $last = count($lines) - 1;
            $q = $lines[$last]['qty'];
            $lines[$last]['vendor_price'] = round((($lines[$last]['vendor_price'] * $q) + $drift) / $q, 4);
        }

        return $lines;
    }

    /**
     * System / bot line after confirmed Flow intents (execution feedback).
     */
    public function appendSystemThreadMessage(int $threadId, string $content): void
    {
        $content = trim($content);
        if ($threadId <= 0 || $content === '' || ! Schema::hasTable('flowchat_messages')) {
            return;
        }

        $insert = [];
        if (Schema::hasColumn('flowchat_messages', 'thread_id')) {
            $insert['thread_id'] = $threadId;
        }
        if (Schema::hasColumn('flowchat_messages', 'sender_id')) {
            $insert['sender_id'] = 0;
        }
        if (Schema::hasColumn('flowchat_messages', 'sender_role')) {
            $insert['sender_role'] = 'bot';
        }
        if (Schema::hasColumn('flowchat_messages', 'message_type')) {
            $insert['message_type'] = 'system';
        }
        if (Schema::hasColumn('flowchat_messages', 'content')) {
            $insert['content'] = $content;
        }
        foreach (['file_path', 'file_name', 'file_size'] as $nullCol) {
            if (Schema::hasColumn('flowchat_messages', $nullCol)) {
                $insert[$nullCol] = null;
            }
        }
        if (Schema::hasColumn('flowchat_messages', 'created_at')) {
            $insert['created_at'] = now();
        }
        if (Schema::hasColumn('flowchat_messages', 'updated_at')) {
            $insert['updated_at'] = now();
        }

        if ($insert === []) {
            return;
        }

        try {
            DB::table('flowchat_messages')->insert($insert);
        } catch (\Throwable $e) {
            report($e);

            return;
        }

        Cache::forget("flowchat:thread:{$threadId}:messages:30");
        Cache::forget("flowchat:thread:{$threadId}:messages:50");
    }

    public function markRead(int $threadId, Employee $user, int $messageId): void
    {
        if ($messageId <= 0 || ! Schema::hasTable('flowchat_thread_reads')) {
            return;
        }

        try {
            $existing = DB::table('flowchat_thread_reads')
                ->where('employee_id', (int) $user->id)
                ->where('thread_id', $threadId)
                ->first();
            $prev = (int) ($existing->last_read_message_id ?? 0);
            $newLast = max($prev, $messageId);
            $upsert = [
                'last_read_message_id' => $newLast,
            ];
            if (Schema::hasColumn('flowchat_thread_reads', 'updated_at')) {
                $upsert['updated_at'] = now();
            }
            if ($existing === null && Schema::hasColumn('flowchat_thread_reads', 'created_at')) {
                $upsert['created_at'] = now();
            }
            DB::table('flowchat_thread_reads')->updateOrInsert(
                ['employee_id' => (int) $user->id, 'thread_id' => $threadId],
                $upsert
            );
        } catch (\Throwable) {
            //
        }
    }

    public function unreadCountForEmployee(int $threadId, int $employeeId): int
    {
        if (! Schema::hasTable('flowchat_messages')) {
            return 0;
        }

        if (! Schema::hasTable('flowchat_thread_reads')
            || ! Schema::hasColumn('flowchat_thread_reads', 'last_read_message_id')) {
            return 0;
        }

        $readRow = DB::table('flowchat_thread_reads')
            ->where('thread_id', $threadId)
            ->where('employee_id', $employeeId)
            ->first();
        if ($readRow === null) {
            return 0;
        }

        $last = (int) ($readRow->last_read_message_id ?? 0);

        return (int) DB::table('flowchat_messages')
            ->where('thread_id', $threadId)
            ->where('id', '>', $last)
            ->count();
    }

    /**
     * @return array<string, mixed>
     */
    public function formatMessageRow(object $row): array
    {
        $sid = (int) ($row->sender_id ?? 0);
        $role = (string) ($row->sender_role ?? '');
        $name = (string) ($row->sender_name ?? '');
        if ($name === '' && $sid === 0) {
            $name = 'System';
        }
        if ($name === '' && $role === 'bot') {
            $name = 'Assistant';
        }

        return [
            'id' => (int) ($row->id ?? 0),
            'thread_id' => (int) ($row->thread_id ?? 0),
            'sender_id' => $sid,
            'sender_role' => $role,
            'sender_name' => $name,
            'message_type' => (string) ($row->message_type ?? ''),
            'content' => (string) ($row->content ?? ''),
            'created_at' => $row->created_at !== null
                ? (string) $row->created_at
                : now()->toDateTimeString(),
        ];
    }

    /**
     * Fetch one message by id (for SSE).
     *
     * @return array<string, mixed>|null
     */
    public function getMessageById(int $messageId): ?array
    {
        if (! Schema::hasTable('flowchat_messages') || $messageId <= 0) {
            return null;
        }

        $sel = ['m.id', 'm.sender_id', 'm.sender_role', 'm.message_type', 'm.content', 'm.created_at', 'e.name as sender_name'];
        if (Schema::hasColumn('flowchat_messages', 'thread_id')) {
            array_unshift($sel, 'm.thread_id');
        }

        $row = Cache::remember(
            "flowchat:message:{$messageId}",
            now()->addMinutes(1),
            fn () => DB::table('flowchat_messages as m')
                ->leftJoin('employees as e', 'e.id', '=', 'm.sender_id')
                ->where('m.id', $messageId)
                ->select($sel)
                ->first()
        );

        return $row ? $this->formatMessageRow($row) : null;
    }
}
