<?php

declare(strict_types=1);

namespace App\Services\Flow;

use App\DTOs\Flow\FlowIntentResult;
use App\Services\IONA\IonLinguisticGuards;
use App\Services\Language\ColloquialMatcher;
use App\Services\Language\FuzzyNormalizer;
use App\Support\Flow\ActionIntentNormalizer;
use App\Support\Flow\StatusIntentNormalizer;

/**
 * Integration contract layer: original parser/fallback raw stays untouched elsewhere;
 * this builds a stable normalized record for external consumers.
 */
final class CommandNormalizer
{
    /** @var array<string, true>|null */
    private static ?array $dictionaryWords = null;

    /**
     * @param  array{thread_id?: int, job_id?: int|null, user_id: int}  $context
     * @return array{
     *     flow_intent: FlowIntentResult,
     *     parser_raw: array<string, mixed>,
     *     normalized: array{
     *         intent: string,
     *         entities: array{customer?: string, amount?: float|int, job_id?: string},
     *         status?: string|null,
     *         normalized_status?: string|null,
     *         normalized_action?: string|null,
     *         action_confidence?: float|null,
     *         fuzzy_tokens: list<string>,
     *         learning_logged: bool,
     *         negation_detected: bool,
     *         intent_resolved: bool,
     *         payment: array{status?: string, amount?: float|int|null, mode?: string|null},
     *         flags: list<string>,
     *         unknown_tokens: list<string>,
     *         confidence: float
     *     },
     *     normalized_commands?: list<array<string, mixed>>
     * }
     */
    public function buildPack(string $message, array $context, FlowIntentService $flowIntentService): array
    {
        $trimmed = trim($message);
        $flow = $flowIntentService->processMessage($trimmed, $context);
        $raw = $flow->raw;

        $parts = $this->splitCompositeInputForBridge($trimmed);
        if (count($parts) <= 1) {
            return [
                'flow_intent' => $flow,
                'parser_raw' => $raw,
                'normalized' => $this->normalize($trimmed, $flow),
            ];
        }

        $normalizedList = [];
        foreach ($parts as $part) {
            $p = trim((string) $part);
            if ($p === '') {
                continue;
            }
            $subFlow = $flowIntentService->processMessage($p, $context);
            $normalizedList[] = $this->normalize($p, $subFlow);
        }

        if ($normalizedList === []) {
            return [
                'flow_intent' => $flow,
                'parser_raw' => $raw,
                'normalized' => $this->normalize($trimmed, $flow),
            ];
        }

        foreach ($normalizedList as &$multiNorm) {
            $multiNorm['requires_confirmation'] = true;
            $c = isset($multiNorm['confidence']) && is_numeric($multiNorm['confidence']) ? (float) $multiNorm['confidence'] : 0.55;
            $multiNorm['confidence'] = round(min($c, 0.6), 2);
        }
        unset($multiNorm);

        return [
            'flow_intent' => $flow,
            'parser_raw' => $raw,
            'normalized' => $normalizedList[0],
            'normalized_commands' => $normalizedList,
        ];
    }

    /**
     * Light pre-normalization: split multi-command user text without touching FlowLogosParser.
     *
     * @return list<string>
     */
    public function splitCompositeInput(string $message): array
    {
        $message = trim($message);
        if ($message === '') {
            return [];
        }

        if (preg_match('/\s+and\s+/iu', $message)) {
            $chunks = preg_split('/\s+and\s+/iu', $message, -1, PREG_SPLIT_NO_EMPTY);
            $chunks = array_map(static fn (string $s): string => trim($s), $chunks);

            return array_values(array_filter($chunks, static fn (string $s): bool => $s !== ''));
        }

        if (str_contains($message, ',') && ! preg_match('/\d,\d{3}\b/', $message)) {
            $chunks = preg_split('/\s*,\s*/u', $message, -1, PREG_SPLIT_NO_EMPTY);
            $chunks = array_map(static fn (string $s): string => trim($s), $chunks);

            return array_values(array_filter($chunks, static fn (string $s): bool => $s !== ''));
        }

        return [$message];
    }

    /**
     * Single entry for bridge + buildPack: implicit dual-intent split, then "and" / comma compositors.
     *
     * @return list<string>
     */
    public function splitCompositeInputForBridge(string $message): array
    {
        $message = trim($message);
        if ($message === '') {
            return [];
        }
        $dual = $this->trySplitImplicitDualIntent($message);
        if ($dual !== null) {
            return $dual;
        }

        return $this->splitCompositeInput($message);
    }

    /**
     * Job/status clause immediately followed by a billing clause (`bill Name …`) without an explicit `and` separator.
     *
     * @return list<string>|null
     */
    public function trySplitImplicitDualIntent(string $message): ?array
    {
        $message = trim($message);
        if ($message === '') {
            return null;
        }
        if (preg_match('/\s+and\s+/iu', $message) === 1) {
            return null;
        }
        if (str_contains($message, ',') && ! preg_match('/\d,\d{3}\b/', $message)) {
            return null;
        }
        if (preg_match('/\b(?:job|order)\s*#?\s*\d+\b/iu', $message) !== 1) {
            return null;
        }
        if (preg_match('/\bbill\s+[A-Za-z]/u', $message) !== 1) {
            return null;
        }
        $parts = preg_split('/\s+(?=\bbill\s+[A-Za-z])/u', $message, 2, PREG_SPLIT_NO_EMPTY);
        if (count($parts) !== 2) {
            return null;
        }
        $a = trim($parts[0]);
        $b = trim($parts[1]);
        if ($a === '' || $b === '') {
            return null;
        }

        return [$a, $b];
    }

    public function normalize(string $message, FlowIntentResult $flowIntent): array
    {
        $raw = $flowIntent->raw;
        $raw = is_array($raw) ? $raw : [];

        $flags = isset($raw['flags']) && is_array($raw['flags']) ? array_values(array_map('strval', $raw['flags'])) : [];
        $unknown = isset($raw['unknown_tokens']) && is_array($raw['unknown_tokens'])
            ? array_values(array_map('strval', $raw['unknown_tokens'])) : [];

        $lower = mb_strtolower($message);

        $fuzzyTokens = FuzzyNormalizer::normalizeSentence($message);
        $intentNegationDetected = self::detectIntentNegationSurface($lower, $fuzzyTokens);
        $canonicalHint = ColloquialMatcher::matchStatus($fuzzyTokens)
            ?? ColloquialMatcher::matchStatusPatternHeuristic($lower);

        $negation = $this->detectPaymentNegation($lower, $flags);

        $payment = is_array($raw['payment'] ?? null) ? $raw['payment'] : [];
        $pStatus = isset($payment['status']) && $payment['status'] !== null && $payment['status'] !== ''
            ? (string) $payment['status']
            : null;
        $pMode = isset($payment['mode']) && $payment['mode'] !== null && $payment['mode'] !== ''
            ? (string) $payment['mode']
            : null;
        $pAmount = $payment['amount'] ?? null;
        if (is_string($pAmount) && is_numeric($pAmount)) {
            $pAmount = str_contains($pAmount, '.') ? (float) $pAmount : (int) $pAmount;
        }

        if ($negation) {
            $pStatus = (str_contains($lower, 'pending') && (str_contains($lower, 'payment') || str_contains($lower, 'pay')))
                ? 'pending'
                : 'unpaid';
        }

        if ($this->shouldForceUnpaidFromTokens($lower)) {
            $pStatus = 'unpaid';
        }

        $extractedAmounts = $this->extractMonetaryAmounts($message);
        if ($extractedAmounts !== []) {
            $bestAmount = max($extractedAmounts);
            if ($pAmount === null || $pAmount === '' || (is_numeric($pAmount) && (float) $pAmount < $bestAmount)) {
                $pAmount = $bestAmount;
            }
        }

        if (! $negation && ($pStatus === null || $pStatus === '') && str_contains($lower, 'pending')
            && (str_contains($lower, 'payment') || str_contains($lower, 'pay'))) {
            $pStatus = 'pending';
        }

        $entities = $this->extractEntities($message, $raw, $pAmount);

        $parserStatus = isset($raw['status']) && $raw['status'] !== null && $raw['status'] !== ''
            ? (string) $raw['status']
            : null;
        [$statusContract, $normalizedStatusEnum] = $this->resolveStatusFields($parserStatus, $lower, $flags);

        if (($statusContract === null || $statusContract === '') && $canonicalHint !== null) {
            $filled = StatusIntentNormalizer::systemStatusFromCanonical($canonicalHint);
            if ($filled !== null && $filled !== '') {
                $statusContract = $filled;
                $normalizedStatusEnum = $canonicalHint;
            }
        }

        $intentStr = $this->deriveIntentLabel($flowIntent, $raw);
        $intentStr = $this->applyContractIntentOverride($message, $entities, $statusContract, $intentStr, $canonicalHint);
        $entities = $this->mergeCreateIntentSeedsFromFlow($flowIntent, $intentStr, $entities);

        $amountOut = null;
        if ($pAmount !== null && $pAmount !== '' && is_numeric($pAmount)) {
            $pf = (float) $pAmount;
            $amountOut = abs($pf - round($pf)) > 0.00001 ? $pf : (int) round($pf);
        }
        if ($amountOut === null && isset($entities['amount'])) {
            $amountOut = $entities['amount'];
        }

        $entities = $this->applyAmountToEntitiesForPaymentIntent($intentStr, $entities, $amountOut);
        $paymentBlock = $this->buildPaymentBlock($intentStr, $pStatus, $pMode, $amountOut);

        $baseConf = round($this->confidenceFloat($raw, $lower, $flags, $unknown, $flowIntent), 4);
        $conf = $this->applyIntentConfidenceBoost($message, $lower, $intentStr, $entities, $statusContract, $amountOut, $baseConf);
        $colloquialInflationSurface = ($canonicalHint !== null) || $this->completionColloquialSurface($lower, $entities);
        if ($colloquialInflationSurface && ! $this->normalizedJobStatusAnchored($entities, $statusContract)) {
            $conf = min($conf, $baseConf + 0.15);
        }
        $conf = round(max(0.0, min(1.0, $conf)), 2);

        $actionDetect = ActionIntentNormalizer::detect($message, $fuzzyTokens);
        $normalizedAction = isset($actionDetect['action']) && is_string($actionDetect['action']) ? $actionDetect['action'] : null;
        $actionConfidence = isset($actionDetect['confidence']) && is_numeric($actionDetect['confidence'])
            ? (float) $actionDetect['confidence'] : null;

        if ($normalizedAction !== null && $normalizedAction !== '') {
            $conf = round(min(1.0, max(0.0, $conf + min(0.08, 0.15))), 2);
        }

        if (IonLinguisticGuards::detectHedge($message)) {
            $conf = round(min($conf, 0.65), 2);
        }

        $normalized = [
            'intent' => $intentStr,
            'entities' => array_filter([
                'customer' => $entities['customer'] ?? null,
                'amount' => $entities['amount'] ?? null,
                'job_id' => $entities['job_id'] ?? null,
                'name' => $entities['name'] ?? null,
                'phone' => $entities['phone'] ?? null,
                'address' => $entities['address'] ?? null,
                'customer_id' => $entities['customer_id'] ?? null,
                'customer_name' => $entities['customer_name'] ?? null,
                'job_type' => $entities['job_type'] ?? null,
                'event_date' => $entities['event_date'] ?? null,
            ], static fn (mixed $v): bool => $v !== null && $v !== ''),
            'status' => $statusContract,
            'normalized_status' => $normalizedStatusEnum,
            'normalized_action' => $normalizedAction,
            'action_confidence' => $actionConfidence,
            'fuzzy_tokens' => $fuzzyTokens,
            'negation_detected' => $intentNegationDetected,
            'hedge_detected' => IonLinguisticGuards::detectHedge($message),
            'learning_logged' => false,
            'payment' => $paymentBlock,
            'flags' => $flags,
            'unknown_tokens' => $unknown,
            'confidence' => $conf,
            'requires_confirmation' => false,
        ];

        $resolved = FinalIntentResolver::resolve($normalized);
        $finalIntent = strtolower(trim((string) ($resolved['intent'] ?? '')));
        $hedge = (bool) ($resolved['hedge_detected'] ?? false);
        $mutable = IonLinguisticGuards::isMutableContractIntent($finalIntent);
        $resolved['requires_confirmation'] = ($hedge && $mutable)
            || ((bool) ($resolved['requires_confirmation'] ?? false));

        return $resolved;
    }

    /**
     * Surface cue for Kairon: lexical negation (execution blocked there for status / domain action).
     *
     * @param  list<string>  $fuzzyTokens
     */
    private static function detectIntentNegationSurface(string $lower, array $fuzzyTokens): bool
    {
        if (preg_match('/\b(?:don\'t|dont|do\s+not|never)\b/u', $lower) === 1) {
            return true;
        }

        if (preg_match('/\bnot\s+(?:done|complete|completed|finished|finish|over|bill(?:ed|ing)?)\b/u', $lower) === 1) {
            return true;
        }

        if (preg_match('/\bno\s+(?:payment|invoice|bill(?:ing)?)\b/u', $lower) === 1) {
            return true;
        }

        if (preg_match('/\b(?:don\'t|dont|do\s+not)\s+(?:complete|finish|bill)\b/u', $lower) === 1) {
            return true;
        }

        foreach ($fuzzyTokens as $t) {
            $t = strtolower(trim((string) $t));
            if (in_array($t, ['dont', 'never'], true)) {
                return true;
            }
            if ($t === 'no' && preg_match('/\bno\s+(?:payment|invoice|bill)\b/u', $lower) === 1) {
                return true;
            }
            if ($t === 'not') {
                if (preg_match('/\bnot\s+sure\b/u', $lower) === 1 || preg_match('/\bnot\s+really\b/u', $lower) === 1) {
                    continue;
                }

                return true;
            }
        }

        return false;
    }

    /**
     * Payment negation safety: never leave parser-originated "paid" when message tokens demand unpaid.
     */
    private function shouldForceUnpaidFromTokens(string $lower): bool
    {
        $payLex = str_contains($lower, 'payment')
            || str_contains($lower, 'pay')
            || str_contains($lower, 'received')
            || str_contains($lower, 'paid')
            || str_contains($lower, 'receive');
        if (! $payLex) {
            return false;
        }

        if (preg_match('/\bnot\b/u', $lower) || preg_match('/\byet\b/u', $lower)) {
            return true;
        }

        return str_contains($lower, 'pending');
    }

    /**
     * @param  array{customer?: string, amount?: float|int, job_id?: string}  $entities
     */
    private function applyContractIntentOverride(string $message, array $entities, ?string $statusContract, string $intentStr, ?string $canonicalStatusHint): string
    {
        if (preg_match('/\b(?:add|create)\s+customer\b/iu', $message)) {
            return 'create_customer';
        }
        if (preg_match('/\bcreate\s+job\s+for\b/iu', $message)) {
            return 'create_job';
        }
        if (preg_match('/create\s+invoice/iu', $message)) {
            return 'create_invoice';
        }

        $invoiceStrong = $this->shouldPreferInvoiceOverBindContract($message, $entities);

        $jid = isset($entities['job_id']) ? trim((string) $entities['job_id']) : '';
        $hasJob = $jid !== '';
        $hasStatus = $statusContract !== null && $statusContract !== '';
        $colloquialComplete = $canonicalStatusHint === 'completed';

        if ($hasJob && ($hasStatus || $colloquialComplete) && ! $invoiceStrong) {
            return 'update_status';
        }

        if ($invoiceStrong) {
            return 'create_invoice';
        }

        if (preg_match('/\breceived\s+[\d]/iu', $message)) {
            return 'record_payment';
        }

        if ($hasStatus && $hasJob) {
            return 'update_status';
        }

        return $intentStr;
    }

    /**
     * Seeds Conductor entities from FlowLogos fallback rows (CREATE_* intents).
     *
     * @param  array{customer?: string, amount?: float|int, job_id?: string, name?: string, phone?: string, address?: string, customer_id?: int, customer_name?: string, job_type?: string, event_date?: string}  $entities
     * @return array{customer?: string, amount?: float|int, job_id?: string, name?: string, phone?: string, address?: string, customer_id?: int, customer_name?: string, job_type?: string, event_date?: string}
     */
    private function mergeCreateIntentSeedsFromFlow(FlowIntentResult $flowIntent, string $intentStr, array $entities): array
    {
        if ($flowIntent->intents === []) {
            return $entities;
        }
        $row = $flowIntent->intents[0];
        $type = (string) ($row['type'] ?? '');
        $data = isset($row['data']) && is_array($row['data']) ? $row['data'] : [];

        if (str_contains($intentStr, 'create_customer') && $type === 'CREATE_CUSTOMER') {
            $n = trim((string) ($data['name'] ?? ''));
            if ($n !== '') {
                $entities['name'] = $n;
                if (! isset($entities['customer']) || trim((string) $entities['customer']) === '') {
                    $entities['customer'] = $n;
                }
            }
            $p = trim((string) ($data['phone'] ?? ''));
            if ($p !== '') {
                $entities['phone'] = $p;
            }
            $a = trim((string) ($data['address'] ?? ''));
            if ($a !== '') {
                $entities['address'] = $a;
            }
        }

        if (str_contains($intentStr, 'create_job') && $type === 'CREATE_JOB') {
            $cid = (int) ($data['customer_id'] ?? 0);
            if ($cid > 0) {
                $entities['customer_id'] = $cid;
            }
            $cn = trim((string) ($data['customer_name'] ?? ''));
            if ($cn !== '') {
                $entities['customer_name'] = $cn;
            }
            $jt = trim((string) ($data['job_type'] ?? ''));
            if ($jt !== '') {
                $entities['job_type'] = $jt;
            }
            $ed = trim((string) ($data['event_date'] ?? ''));
            if ($ed !== '') {
                $entities['event_date'] = $ed;
            }
        }

        return $entities;
    }

    /**
     * Completion-style colloquial surface (used to cap confidence boosts).
     *
     * @param  array{customer?: string, amount?: float|int, job_id?: string}  $entities
     */
    private function completionColloquialSurface(string $lower, array $entities): bool
    {
        if (str_contains($lower, 'work') && str_contains($lower, 'over')
            && isset($entities['job_id']) && trim((string) $entities['job_id']) !== '') {
            return true;
        }

        if (preg_match('/\b(?:wrapped|mudinju|pochu|aachu|achu|panniten)\b/u', $lower) === 1) {
            return true;
        }

        return false;
    }

    /**
     * @param  array{customer?: string, amount?: float|int, job_id?: string}  $entities
     */
    private function normalizedJobStatusAnchored(array $entities, ?string $statusContract): bool
    {
        $jid = isset($entities['job_id']) ? trim((string) $entities['job_id']) : '';

        return $jid !== '' && $statusContract !== null && $statusContract !== '';
    }

    /**
     * Disambiguate commercial "bill / invoice" + customer + amount from bindery BIND (action_execute → update_status).
     *
     * @param  array{customer?: string, amount?: float|int, job_id?: string}  $entities
     */
    private function shouldPreferInvoiceOverBindContract(string $message, array $entities): bool
    {
        $lower = mb_strtolower($message);
        $customer = isset($entities['customer']) ? trim((string) $entities['customer']) : '';
        $hasCust = $customer !== '';
        $amt = $entities['amount'] ?? null;
        $hasAmt = is_numeric($amt) && (float) $amt > 0;

        if (str_contains($lower, 'invoice') && ($hasCust || $hasAmt)) {
            return true;
        }
        if (preg_match('/\bmake\s+bill\b/u', $lower) === 1) {
            return true;
        }
        if ($hasCust && $hasAmt && preg_match('/\bbill\s+[a-z]/iu', $message) === 1) {
            return true;
        }

        return false;
    }

    /**
     * @param  array{customer?: string, amount?: float|int, job_id?: string}  $entities
     * @return array{customer?: string, amount?: float|int, job_id?: string}
     */
    private function applyAmountToEntitiesForPaymentIntent(string $intentStr, array $entities, mixed $amountOut): array
    {
        if ($amountOut === null || $amountOut === '') {
            return $entities;
        }

        if ($intentStr === 'record_payment' || $intentStr === 'payment' || $intentStr === 'payment_update') {
            if (! isset($entities['amount'])) {
                $pf = (float) $amountOut;
                $entities['amount'] = abs($pf - round($pf)) > 0.00001 ? $pf : (int) round($pf);
            }
        }

        if ($intentStr === 'create_invoice' && ! isset($entities['amount'])) {
            $pf = (float) $amountOut;
            $entities['amount'] = abs($pf - round($pf)) > 0.00001 ? $pf : (int) round($pf);
        }

        return $entities;
    }

    /**
     * @return array{status: string|null, amount: float|int|null, mode: string|null}
     */
    private function buildPaymentBlock(string $intentStr, ?string $pStatus, ?string $pMode, mixed $amountOut): array
    {
        $amt = $amountOut;
        if (($intentStr === 'record_payment' || $intentStr === 'payment' || $intentStr === 'payment_update')
            && $amt !== null && $amt !== '' && is_numeric($amt)) {
            $pf = (float) $amt;
            $amt = abs($pf - round($pf)) > 0.00001 ? $pf : (int) round($pf);
        } elseif ($intentStr === 'create_invoice' && $amt !== null && $amt !== '' && is_numeric($amt)) {
            $pf = (float) $amt;
            $amt = abs($pf - round($pf)) > 0.00001 ? $pf : (int) round($pf);
        }

        return [
            'status' => $pStatus,
            'amount' => $amt,
            'mode' => $pMode,
        ];
    }

    /**
     * @param  array{customer?: string, amount?: float|int, job_id?: string}  $entities
     */
    private function applyIntentConfidenceBoost(
        string $message,
        string $lower,
        string $intentStr,
        array $entities,
        ?string $statusContract,
        mixed $amountOut,
        float $conf
    ): float {
        if (preg_match('/\breceived\s+[\d][\d,\.]*/iu', $message)) {
            return max($conf, 0.7);
        }

        if ($intentStr === 'create_invoice'
            && isset($entities['customer'])
            && trim((string) $entities['customer']) !== '') {
            return max($conf, 0.65);
        }

        if ($intentStr === 'create_customer'
            && trim((string) ($entities['name'] ?? '')) !== ''
            && trim((string) ($entities['phone'] ?? '')) !== '') {
            return max($conf, 0.9);
        }

        if ($intentStr === 'create_job'
            && trim((string) ($entities['job_type'] ?? '')) !== ''
            && (
                ((int) ($entities['customer_id'] ?? 0)) > 0
                || trim((string) ($entities['customer_name'] ?? '')) !== ''
            )) {
            return max($conf, 0.9);
        }

        if ($intentStr === 'update_status'
            && isset($entities['job_id'])
            && trim((string) $entities['job_id']) !== ''
            && $statusContract !== null && $statusContract !== '') {
            return max($conf, 0.65);
        }

        if ($intentStr === 'update_status'
            && isset($entities['job_id'])
            && trim((string) $entities['job_id']) !== ''
            && str_contains($lower, 'work')
            && str_contains($lower, 'over')) {
            return min(1.0, $conf + 0.08);
        }

        if ($amountOut !== null && $amountOut !== '' && is_numeric($amountOut) && (float) $amountOut > 0
            && preg_match('/\bfrom\b/iu', $lower)
            && preg_match('/\breceived\b/iu', $lower)) {
            return max($conf, 0.7);
        }

        return $conf;
    }

    /**
     * @param  list<string>  $flags
     */
    private function detectPaymentNegation(string $lower, array $flags): bool
    {
        $patterns = [
            'not received', 'not paid', 'not yet', "haven't paid", 'havent paid', 'no payment received',
            'yet to receive', 'yet to be received', 'payment not received', 'not yet received',
            'unpaid', 'without payment', 'without pay',
        ];
        foreach ($patterns as $p) {
            if (str_contains($lower, $p)) {
                return true;
            }
        }
        if (str_contains($lower, 'yet') && (str_contains($lower, 'received') || str_contains($lower, 'paid') || str_contains($lower, 'payment'))) {
            return true;
        }

        if (in_array('negation_unknown', $flags, true) && preg_match('/\bnot\b/u', $lower)) {
            return true;
        }

        if (preg_match('/\bnot\b/u', $lower) && (str_contains($lower, 'paid') || str_contains($lower, 'received') || str_contains($lower, 'payment'))) {
            return true;
        }

        return false;
    }

    /**
     * @return list<float|int>
     */
    private function extractMonetaryAmounts(string $message): array
    {
        $amounts = [];
        $normalized = preg_replace('/[\x{20B9}]/u', '₹', $message);

        if (preg_match_all('/(?:₹|rs\.?\s*|inr\s*)([\d][\d,\.]*)/iu', $normalized, $m)) {
            foreach ($m[1] as $n) {
                $v = (float) str_replace(',', '', (string) $n);
                if ($v > 0) {
                    $amounts[] = $v;
                }
            }
        }

        if (preg_match_all('/([\d][\d,\.]*)\s*(?:₹|rs\.?|inr)\b/iu', $normalized, $m2)) {
            foreach ($m2[1] as $n) {
                $v = (float) str_replace(',', '', (string) $n);
                if ($v > 0) {
                    $amounts[] = $v;
                }
            }
        }

        if (preg_match_all('/(?:received|paid|pay|bill|advance|invoice|cash)\s*(?:of|for)?\s*([\d][\d,\.]*)/iu', $message, $m3)) {
            foreach ($m3[1] as $n) {
                $v = (float) str_replace(',', '', (string) $n);
                if ($v >= 100) {
                    $amounts[] = $v;
                }
            }
        }

        if (preg_match_all('/\bbill\s+[A-Za-z][A-Za-z]+\s+(\d{3,})\b/u', $message, $mBillName)) {
            foreach ($mBillName[1] as $n) {
                $v = (float) $n;
                if ($v >= 100) {
                    $amounts[] = $v;
                }
            }
        }

        if (preg_match_all('/\b(\d+(?:\.\d+)?)\s*k\b/iu', $message, $mK)) {
            foreach ($mK[1] as $n) {
                $v = round((float) $n * 1000, 2);
                if ($v >= 100) {
                    $amounts[] = $v;
                }
            }
        }

        if (preg_match_all('/\b([\d]{1,3}(?:,\d{3})+)\b/u', $message, $m4)) {
            foreach ($m4[1] as $n) {
                $v = (float) str_replace(',', '', (string) $n);
                if ($v >= 100) {
                    $amounts[] = $v;
                }
            }
        }

        if (preg_match('/create\s+invoice|invoice\s+for/iu', $message)) {
            $stripped = preg_replace('/\bjob\s*#?\s*\d+/iu', '', $message) ?? $message;
            if (preg_match_all('/\b(\d{4,})\b/', $stripped, $mInv)) {
                foreach ($mInv[1] as $n) {
                    $v = (float) $n;
                    if ($v >= 100) {
                        $amounts[] = $v;
                    }
                }
            }
        }

        if (preg_match('/\b(?:for|from)\s+[A-Za-z][A-Za-z]*\s+(\d{3,})\b/u', $message, $mNameAmt)) {
            $v = (float) $mNameAmt[1];
            if ($v >= 100) {
                $amounts[] = $v;
            }
        }

        return $amounts;
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return array{customer?: string, amount?: float|int, job_id?: string}
     */
    private function extractEntities(string $message, array $raw, mixed $paymentAmount): array
    {
        $out = [];
        $known = $this->dictionaryWordSet();

        if (preg_match('/\b(?:job|order)(?:\s+id)?\s*#?\s*(\d+)\b/iu', $message, $mj)) {
            $out['job_id'] = (string) $mj[1];
        }

        if (! isset($out['job_id']) && preg_match('/\bwork\s+over\s+(?:job\s*)?#?(\d+)\b/iu', $message, $mw)) {
            $cand = (int) $mw[1];
            if ($cand > 0 && $cand < 10000) {
                $out['job_id'] = (string) $cand;
            }
        }

        if (! isset($out['job_id']) && preg_match('/\bwrapped\s+(?:job\s*)?#?(\d+)\b/iu', $message, $mwrap)) {
            $out['job_id'] = (string) $mwrap[1];
        }

        if (! isset($out['job_id']) && preg_match('/\bfinished\s+for\s+(?:job\s*)?#?(\d+)\b/iu', $message, $mfin)) {
            $out['job_id'] = (string) $mfin[1];
        }

        if (isset($raw['job_id']) && is_string($raw['job_id']) && $raw['job_id'] !== '') {
            $out['job_id'] = (string) $raw['job_id'];
        }

        if (is_numeric($paymentAmount)) {
            $out['amount'] = str_contains((string) $paymentAmount, '.') ? (float) $paymentAmount : (int) $paymentAmount;
        }

        $names = [];
        if (preg_match_all('/\b([A-Z][a-z]{1,30})\b/u', $message, $mx)) {
            $stop = array_flip([
                'job', 'order', 'id', 'from', 'for', 'and', 'the', 'cash', 'gpay', 'not', 'yet', 'pending',
                'received', 'invoice', 'payment', 'advance', 'bill', 'create', 'add', 'customer', 'mark', 'completed',
                'printing', 'delayed', 'design', 'started', 'work', 'pls', 'bro', 'something', 'wrong', 'urgent', 'fast',
            ]);
            foreach ($mx[1] as $word) {
                $lw = mb_strtolower($word);
                if (isset($stop[$lw]) || isset($known[$lw])) {
                    continue;
                }
                $names[] = $word;
            }
        }
        if ($names !== []) {
            $out['customer'] = implode(' ', array_unique($names));
        }

        $person = $raw['person'] ?? null;
        if (is_string($person) && $person !== '' && mb_strtolower($person) !== 'customer' && ! isset($out['customer'])) {
            $out['customer'] = $person;
        }

        return $out;
    }

    /**
     * @return array<string, true>
     */
    private function dictionaryWordSet(): array
    {
        if (self::$dictionaryWords !== null) {
            return self::$dictionaryWords;
        }

        $dict = (array) config('flowlogos_dictionary_v2', []);
        $s = [];
        foreach (['canonical_map', 'phrases', 'types', 'negation'] as $k) {
            foreach (array_keys((array) ($dict[$k] ?? [])) as $w) {
                $s[mb_strtolower((string) $w)] = true;
            }
        }

        return self::$dictionaryWords = $s;
    }

    /**
     * @param  list<string>  $flags
     * @return array{0: ?string, 1: ?string} [system status label, normalized_status enum]
     */
    private function resolveStatusFields(?string $parserStatus, string $lowerMessage, array $flags): array
    {
        $fromParser = StatusIntentNormalizer::mapParserTokenToSystemStatus($parserStatus);
        $canonicalMsg = StatusIntentNormalizer::inferCanonicalFromMessage($lowerMessage, $flags);
        $fromMessage = StatusIntentNormalizer::systemStatusFromCanonical($canonicalMsg);

        $system = $fromParser ?? $fromMessage;

        if ($fromParser !== null) {
            $canonical = StatusIntentNormalizer::canonicalFromParserToken($parserStatus);
        } else {
            $canonical = $canonicalMsg;
        }

        if ($canonical === null && $system !== null) {
            $canonical = StatusIntentNormalizer::canonicalFallbackFromSystem($system);
        }

        if ($system === null) {
            if (str_contains($lowerMessage, 'delayed')) {
                $system = 'On Hold';
            }
        }

        return [$system, $canonical];
    }

    /**
     * @param  array<string, mixed>  $raw
     * @param  list<string>  $flags
     * @param  list<string>  $unknown
     */
    private function confidenceFloat(array $raw, string $lowerMessage, array $flags, array $unknown, FlowIntentResult $flow): float
    {
        $band = $raw['confidence'] ?? null;
        $c = -1.0;
        if (is_string($band)) {
            $c = match ($band) {
                'high' => 0.9,
                'medium' => 0.6,
                'low' => 0.3,
                default => -1.0,
            };
        }
        if ($c < 0 && is_numeric($band)) {
            $c = (float) $band;
            if ($c > 1.0) {
                $c = min(1.0, $c / 100);
            }
        }

        if ($c < 0) {
            $c = $flow->overallConfidence;
        }

        $unclear = in_array('no_anchor', $flags, true)
            || count($unknown) > 3
            || (in_array('negation_unknown', $flags, true) && str_contains($lowerMessage, 'not'))
            || in_array('unknown_number', $flags, true);

        if ($unclear) {
            $c = min($c, 0.5);
        }

        return round(max(0.0, min(1.0, $c)), 4);
    }

    /**
     * @param  array<string, mixed>  $raw
     */
    private function deriveIntentLabel(FlowIntentResult $flow, array $raw): string
    {
        if ($flow->intents !== []) {
            return strtolower(implode('+', array_map(static fn (array $i): string => (string) ($i['type'] ?? ''), $flow->intents)));
        }

        if (isset($raw['intent']) && is_string($raw['intent']) && $raw['intent'] !== '') {
            return strtolower((string) $raw['intent']);
        }

        $parts = [];
        if (! empty($raw['action'])) {
            $parts[] = 'action_'.(string) $raw['action'];
        }
        if (! empty($raw['status'])) {
            $parts[] = 'status_change';
        }
        $pay = $raw['payment'] ?? [];
        if (is_array($pay) && ((isset($pay['status']) && $pay['status'] !== null && $pay['status'] !== '') || (isset($pay['amount']) && $pay['amount'] !== null && $pay['amount'] !== ''))) {
            $parts[] = 'payment';
        }

        return $parts !== [] ? implode('_', $parts) : 'unknown';
    }
}
