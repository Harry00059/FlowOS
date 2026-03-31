<?php

declare(strict_types=1);

namespace App\Support\Smoke;

use Throwable;

/**
 * Builds the JSON row for smoke output from HTTP payload + optional Kairon log tap (no core mutations).
 */
final class KaironSmokeRecordBuilder
{
    /**
     * @param  array<string, mixed>  $payload
     * @param  list<array<string, mixed>>  $kaironLogs
     * @param  list<array<string, mixed>>  $errors
     * @return array<string, mixed>
     */
    public static function build(
        string $input,
        array $payload,
        int $httpStatus,
        ?Throwable $throwable,
        array $kaironLogs,
        float $durationMs,
        array $errors,
    ): array {
        $data = isset($payload['data']) && is_array($payload['data']) ? $payload['data'] : [];
        $norm = isset($data['normalized']) && is_array($data['normalized']) ? $data['normalized'] : [];
        $parser = isset($data['parser_raw']) && is_array($data['parser_raw']) ? $data['parser_raw'] : [];

        $lastK = self::lastKaironLog($kaironLogs);
        $respKairon = isset($data['kairon']) && is_array($data['kairon']) ? $data['kairon'] : null;

        $kBlock = self::inferKaironBlock($payload, $httpStatus, $lastK, $respKairon, $throwable);

        $flowIntentStr = null;
        if (isset($parser['intent']) && is_string($parser['intent'])) {
            $flowIntentStr = $parser['intent'];
        } elseif (isset($norm['intent']) && is_string($norm['intent'])) {
            $flowIntentStr = $norm['intent'];
        }

        $flags = isset($norm['flags']) && is_array($norm['flags']) ? array_values(array_map('strval', $norm['flags'])) : (
            isset($parser['flags']) && is_array($parser['flags']) ? array_values(array_map('strval', $parser['flags'])) : []
        );
        $unknown = isset($norm['unknown_tokens']) && is_array($norm['unknown_tokens'])
            ? array_values(array_map('strval', $norm['unknown_tokens']))
            : (isset($parser['unknown_tokens']) && is_array($parser['unknown_tokens'])
                ? array_values(array_map('strval', $parser['unknown_tokens']))
                : []);

        $conf = null;
        if (isset($norm['confidence']) && is_numeric($norm['confidence'])) {
            $conf = (float) $norm['confidence'];
        }

        $ionaWarn = self::inferIonaWarn($lastK, $respKairon, $payload);
        $ionaConf = isset($data['overall_confidence']) && is_numeric($data['overall_confidence'])
            ? (float) $data['overall_confidence']
            : null;
        $suggestions = [];
        if (isset($data['structured_suggestions']) && is_array($data['structured_suggestions'])) {
            $suggestions = $data['structured_suggestions'];
        } elseif (isset($data['suggestions']) && is_array($data['suggestions'])) {
            $suggestions = $data['suggestions'];
        }

        $exec = self::inferExecution($payload, $httpStatus, $throwable, $kBlock['decision']);

        $drift = self::inferDrift($throwable, $payload);

        $final = self::inferFinalState($payload);

        if ($throwable !== null) {
            $errors[] = [
                'class' => $throwable::class,
                'message' => $throwable->getMessage(),
            ];
        }

        $entityResolution = isset($data['entity_resolution']) && is_array($data['entity_resolution'])
            ? $data['entity_resolution']
            : [
                'attempted' => false,
                'resolved' => false,
                'job_id' => null,
            ];

        $flowchatControl = isset($data['flowchat_control']) && is_array($data['flowchat_control'])
            ? $data['flowchat_control']
            : [
                'blocked' => false,
                'passed_to_kairon' => false,
                'reason' => 'not_present',
            ];

        $pipelineDebug = self::inferPipelineDebug(
            $payload,
            $httpStatus,
            $data,
            $parser,
            $norm,
            $flowIntentStr,
            $conf,
            $kaironLogs,
            $throwable,
            $kBlock,
            $entityResolution,
            $flowchatControl,
        );

        $learningLogged = (isset($data['learning_logged']) && $data['learning_logged'] === true)
            || (isset($norm['learning_logged']) && $norm['learning_logged'] === true);

        return [
            'input' => $input,
            'flowlogos' => [
                'intent' => $flowIntentStr,
                'confidence' => $conf,
                'flags' => $flags,
                'unknown_tokens' => $unknown,
            ],
            'entity_resolution' => $entityResolution,
            'flowchat_control' => $flowchatControl,
            'requires_confirmation' => isset($data['requires_confirmation']) ? (bool) $data['requires_confirmation'] : false,
            'iona' => [
                'warn' => $ionaWarn,
                'confidence' => $ionaConf,
                'suggestions' => $suggestions,
            ],
            'kairon' => $kBlock + [
                'rate_limited' => $httpStatus === 429,
            ],
            'pipeline_debug' => $pipelineDebug,
            'execution' => $exec,
            'idempotency' => [
                'key' => null,
                'status' => 'none',
            ],
            'drift' => $drift,
            'final_state' => $final,
            'errors' => $errors,
            'duration_ms' => (int) round($durationMs),
            'learning_logged' => $learningLogged,
            'http_status' => $httpStatus,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $kaironLogs
     * @return array<string, mixed>|null
     */
    private static function lastKaironLog(array $kaironLogs): ?array
    {
        if ($kaironLogs === []) {
            return null;
        }

        return $kaironLogs[array_key_last($kaironLogs)];
    }

    /**
     * @param  array<string, mixed>|null  $lastK
     * @param  array<string, mixed>|null  $respKairon
     * @return array{decision: string, reason: ?string, decision_id: ?string}
     */
    private static function inferKaironBlock(
        array $payload,
        int $httpStatus,
        ?array $lastK,
        ?array $respKairon,
        ?Throwable $throwable,
    ): array {
        if ($httpStatus === 429) {
            return [
                'decision' => 'blocked',
                'reason' => 'rate_limited_http',
                'decision_id' => is_array($lastK) ? self::stringOrNull($lastK['decision_id'] ?? null) : null,
            ];
        }

        if ($httpStatus === 422) {
            return [
                'decision' => 'blocked',
                'reason' => (string) ($payload['text'] ?? 'http_422_validation'),
                'decision_id' => is_array($lastK) ? self::stringOrNull($lastK['decision_id'] ?? null) : null,
            ];
        }

        if ($throwable !== null) {
            $msg = $throwable->getMessage();

            return [
                'decision' => 'error',
                'reason' => $msg,
                'decision_id' => is_array($lastK) ? self::stringOrNull($lastK['decision_id'] ?? null) : null,
            ];
        }

        if (is_array($respKairon)) {
            $decision = self::mapKaironStatusToDecision((string) ($respKairon['status'] ?? ''));

            return [
                'decision' => $decision,
                'reason' => isset($respKairon['reason']) ? (string) $respKairon['reason'] : null,
                'decision_id' => is_array($lastK) ? self::stringOrNull($lastK['decision_id'] ?? null) : null,
            ];
        }

        $type = (string) ($payload['type'] ?? '');
        if ($type === 'confirmation') {
            return [
                'decision' => 'confirm',
                'reason' => 'flowchat_confirmation_required_before_execution',
                'decision_id' => is_array($lastK) ? self::stringOrNull($lastK['decision_id'] ?? null) : null,
            ];
        }

        if ($type === 'fallback') {
            return [
                'decision' => 'blocked',
                'reason' => 'flowchat_fallback_tier',
                'decision_id' => is_array($lastK) ? self::stringOrNull($lastK['decision_id'] ?? null) : null,
            ];
        }

        $text = (string) ($payload['text'] ?? '');
        if ($type === 'message' && str_contains($text, 'Did you mean')) {
            return [
                'decision' => 'blocked',
                'reason' => 'flowchat_suggest_tier',
                'decision_id' => is_array($lastK) ? self::stringOrNull($lastK['decision_id'] ?? null) : null,
            ];
        }

        if ($type === 'message' && str_contains($text, 'Suggestions were recently shown')) {
            return [
                'decision' => 'blocked',
                'reason' => 'flowchat_suggest_suppressed',
                'decision_id' => is_array($lastK) ? self::stringOrNull($lastK['decision_id'] ?? null) : null,
            ];
        }

        if (is_array($lastK) && isset($lastK['status'])) {
            $st = (string) $lastK['status'];
            $decision = in_array($st, ['approved', 'blocked', 'confirm', 'error'], true) ? $st : self::mapKaironStatusToDecision($st);

            return [
                'decision' => $decision,
                'reason' => isset($lastK['reason']) ? (string) $lastK['reason'] : null,
                'decision_id' => self::stringOrNull($lastK['decision_id'] ?? null),
            ];
        }

        if ($type === 'message' && str_contains($text, 'FlowChat is disabled')) {
            return [
                'decision' => 'error',
                'reason' => 'flowchat_disabled',
                'decision_id' => null,
            ];
        }

        if ($type === 'error') {
            return [
                'decision' => 'blocked',
                'reason' => $text !== '' ? $text : 'unknown_error_response',
                'decision_id' => is_array($lastK) ? self::stringOrNull($lastK['decision_id'] ?? null) : null,
            ];
        }

        if ($type === 'message') {
            return [
                'decision' => 'approved',
                'reason' => null,
                'decision_id' => is_array($lastK) ? self::stringOrNull($lastK['decision_id'] ?? null) : null,
            ];
        }

        return [
            'decision' => 'error',
            'reason' => 'unclassified_response_type:'.($type !== '' ? $type : 'empty'),
            'decision_id' => is_array($lastK) ? self::stringOrNull($lastK['decision_id'] ?? null) : null,
        ];
    }

    private static function mapKaironStatusToDecision(string $status): string
    {
        return match ($status) {
            'approved' => 'approved',
            'requires_confirmation' => 'confirm',
            'blocked' => 'blocked',
            'confirm' => 'confirm',
            default => 'error',
        };
    }

    /**
     * @param  array<string, mixed>|null  $lastK
     * @param  array<string, mixed>|null  $respKairon
     */
    private static function inferIonaWarn(?array $lastK, ?array $respKairon, array $payload): ?string
    {
        $haystacks = [];
        if (is_array($lastK) && isset($lastK['reason'])) {
            $haystacks[] = (string) $lastK['reason'];
        }
        if (is_array($respKairon) && isset($respKairon['reason'])) {
            $haystacks[] = (string) $respKairon['reason'];
        }
        foreach ($haystacks as $h) {
            if (stripos($h, 'iona') !== false || stripos($h, 'warn') !== false) {
                return $h !== '' ? $h : null;
            }
        }

        $warnings = (is_array($lastK) && is_array($lastK['warnings'] ?? null)) ? $lastK['warnings'] : [];
        if ($warnings !== []) {
            return (string) ($warnings[0] ?? null);
        }

        return null;
    }

    /**
     * @return array{attempted: bool, allowed: bool, blocked_by_seal: bool}
     */
    private static function inferExecution(array $payload, int $httpStatus, ?Throwable $throwable, string $kDecision): array
    {
        $type = (string) ($payload['type'] ?? '');
        $msg = (string) ($payload['text'] ?? '');
        $data = isset($payload['data']) && is_array($payload['data']) ? $payload['data'] : [];
        $flowchatCtl = isset($data['flowchat_control']) && is_array($data['flowchat_control']) ? $data['flowchat_control'] : null;
        $flowchatPassed = is_array($flowchatCtl) && (($flowchatCtl['passed_to_kairon'] ?? false) === true);
        $sealBlock = $throwable !== null && (
            str_contains($throwable->getMessage(), 'BYPASS')
            || str_contains($throwable->getMessage(), 'not sealed')
            || str_contains($throwable->getMessage(), 'Kairon:')
        );

        $suggestHold = ($type === 'message' && (str_contains($msg, 'Did you mean') || str_contains($msg, 'Suggestions were recently shown')));
        $confirmHold = ($type === 'confirmation') && ! $flowchatPassed;
        $fallback = $type === 'fallback';

        $attempted = in_array($httpStatus, [200, 422], true)
            && ! $suggestHold
            && ! $confirmHold
            && ! $fallback
            && (in_array($type, ['message', 'error'], true));

        $allowed = $httpStatus === 200
            && $type === 'message'
            && ! $suggestHold
            && $kDecision === 'approved'
            && $throwable === null
            && ! str_contains(strtolower($msg), 'blocked by kairon')
            && ! str_contains(strtolower($msg), 'confirmation required');

        return [
            'attempted' => $attempted,
            'allowed' => $allowed,
            'blocked_by_seal' => $sealBlock,
        ];
    }

    /**
     * @return array{checked: bool, result: string}
     */
    private static function inferDrift(?Throwable $throwable, array $payload): array
    {
        if ($throwable !== null && str_contains($throwable->getMessage(), 'drift')) {
            return ['checked' => true, 'result' => 'mismatch'];
        }
        $t = (string) ($payload['text'] ?? '');
        if (str_contains($t, 'drift')) {
            return ['checked' => true, 'result' => 'mismatch'];
        }

        return ['checked' => false, 'result' => 'skipped'];
    }

    /**
     * @return array{status_changed: bool, payment_applied: bool}
     */
    private static function inferFinalState(array $payload): array
    {
        $text = strtolower((string) ($payload['text'] ?? ''));
        $data = isset($payload['data']) && is_array($payload['data']) ? $payload['data'] : [];

        $statusChanged = str_contains($text, 'marked as')
            || str_contains($text, 'status updated')
            || (isset($data['status']) && is_string($data['status']) && $data['status'] !== '');

        $paymentApplied = str_contains($text, 'payment marked')
            || str_contains($text, 'payment update noted')
            || str_contains($text, '💰');

        return [
            'status_changed' => $statusChanged,
            'payment_applied' => $paymentApplied,
        ];
    }

    /**
     * Read-only observability: why FlowChat smoke rows did not reach Kairon (or what happened downstream).
     *
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $parser
     * @param  array<string, mixed>  $norm
     * @param  list<array<string, mixed>>  $kaironLogs
     * @param  array{decision: string, reason: ?string, decision_id: ?string}  $kBlock
     * @param  array{attempted?: bool, resolved?: bool, job_id?: int|null}  $entityResolution
     * @param  array{blocked?: bool, passed_to_kairon?: bool, reason?: string}  $flowchatControl
     * @return array{
     *     flowlogos_parsed: bool,
     *     intent_detected: string|null,
     *     confidence: float|null,
     *     normalized_created: bool,
     *     normalized_type: string|null,
     *     execution_eligible: bool,
     *     blocked_stage: string,
     *     blocked_reason: string
     * }
     */
    private static function inferPipelineDebug(
        array $payload,
        int $httpStatus,
        array $data,
        array $parser,
        array $norm,
        ?string $flowIntentStr,
        ?float $confFromNorm,
        array $kaironLogs,
        ?Throwable $throwable,
        array $kBlock,
        array $entityResolution,
        array $flowchatControl,
    ): array {
        $type = (string) ($payload['type'] ?? '');
        $text = (string) ($payload['text'] ?? '');

        $flowlogosParsed = self::isFlowlogosStructured($parser);
        $normalizedCreated = self::isNormalizedContractPresent($norm);
        $normalizedType = isset($norm['intent']) && is_string($norm['intent']) && trim($norm['intent']) !== ''
            ? (string) $norm['intent']
            : null;

        $intentDetected = self::intentDetectedForDebug($flowIntentStr, $parser, $norm);

        $confidence = $confFromNorm;
        if ($confidence === null && isset($parser['confidence']) && is_numeric($parser['confidence'])) {
            $confidence = (float) $parser['confidence'];
        }
        if ($confidence === null && isset($data['overall_confidence']) && is_numeric($data['overall_confidence'])) {
            $confidence = (float) $data['overall_confidence'];
        }

        $flowchatEarly = self::isFlowchatEarlyExit($type, $text, $httpStatus);
        $reachedKairon = $kaironLogs !== [] || (isset($data['kairon']) && is_array($data['kairon']));
        $executionEligible = self::inferExecutionEligible(
            $httpStatus,
            $flowchatEarly,
            $reachedKairon,
            $entityResolution,
            $normalizedCreated,
            $flowIntentStr,
            $flowchatControl,
        );

        [$blockedStage, $blockedReason] = self::inferPipelineBlockedStage(
            $httpStatus,
            $type,
            $text,
            $flowlogosParsed,
            $intentDetected,
            $normalizedCreated,
            $reachedKairon,
            $throwable,
            $kBlock,
        );

        return [
            'flowlogos_parsed' => $flowlogosParsed,
            'intent_detected' => $intentDetected,
            'confidence' => $confidence,
            'normalized_created' => $normalizedCreated,
            'normalized_type' => $normalizedType,
            'execution_eligible' => $executionEligible,
            'blocked_stage' => $blockedStage,
            'blocked_reason' => $blockedReason,
        ];
    }

    /**
     * @param  array{attempted?: bool, resolved?: bool, job_id?: int|null}  $entityResolution
     * @param  array{blocked?: bool, passed_to_kairon?: bool, reason?: string}  $flowchatControl
     */
    private static function inferExecutionEligible(
        int $httpStatus,
        bool $flowchatEarly,
        bool $reachedKairon,
        array $entityResolution,
        bool $normalizedCreated,
        ?string $flowIntentStr,
        array $flowchatControl,
    ): bool {
        if ($httpStatus === 422 || $httpStatus === 429) {
            return false;
        }
        if (! $reachedKairon) {
            return false;
        }
        $baseline = ($entityResolution['resolved'] ?? false)
            && $normalizedCreated
            && self::hasUsefulClassifiedIntent($flowIntentStr);
        if (($flowchatControl['passed_to_kairon'] ?? false) === true) {
            return true;
        }
        if ($baseline && ! $flowchatEarly) {
            return true;
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $parser
     */
    private static function isFlowlogosStructured(array $parser): bool
    {
        if ($parser === []) {
            return false;
        }

        return isset($parser['intent'])
            || isset($parser['type'])
            || isset($parser['flags'])
            || isset($parser['unknown_tokens'])
            || isset($parser['tokens'])
            || isset($parser['entities']);
    }

    /**
     * Normalized contract row from FlowIntent pack (proxy for “conductor-ready” shape in HTTP payload).
     *
     * @param  array<string, mixed>  $norm
     */
    private static function isNormalizedContractPresent(array $norm): bool
    {
        if ($norm === []) {
            return false;
        }

        $intent = isset($norm['intent']) ? strtolower(trim((string) $norm['intent'])) : '';

        return $intent !== '' && $intent !== 'unknown';
    }

    /**
     * @param  array<string, mixed>  $parser
     * @param  array<string, mixed>  $norm
     */
    private static function intentDetectedForDebug(?string $flowIntentStr, array $parser, array $norm): ?string
    {
        if ($flowIntentStr !== null && trim($flowIntentStr) !== '') {
            return $flowIntentStr;
        }
        if (isset($parser['intent']) && is_string($parser['intent']) && trim($parser['intent']) !== '') {
            return (string) $parser['intent'];
        }
        if (isset($norm['intent']) && is_string($norm['intent']) && trim($norm['intent']) !== '') {
            return (string) $norm['intent'];
        }

        return null;
    }

    private static function hasUsefulClassifiedIntent(?string $intent): bool
    {
        if ($intent === null || trim($intent) === '') {
            return false;
        }

        return strtoupper(trim($intent)) !== 'UNKNOWN';
    }

    private static function isFlowchatEarlyExit(string $type, string $text, int $httpStatus): bool
    {
        if ($type === 'fallback' || $type === 'confirmation') {
            return true;
        }
        if ($type === 'message' && (str_contains($text, 'Did you mean') || str_contains($text, 'Suggestions were recently shown'))) {
            return true;
        }
        if ($httpStatus === 404 && str_contains($text, 'FlowChat is disabled')) {
            return true;
        }

        return false;
    }

    /**
     * @param  array{decision: string, reason: ?string, decision_id: ?string}  $kBlock
     * @return array{0: string, 1: string}
     */
    private static function inferPipelineBlockedStage(
        int $httpStatus,
        string $type,
        string $text,
        bool $flowlogosParsed,
        ?string $intentDetected,
        bool $normalizedCreated,
        bool $reachedKairon,
        ?Throwable $throwable,
        array $kBlock,
    ): array {
        if ($throwable !== null) {
            return ['unknown', 'exception: '.$throwable->getMessage()];
        }
        if ($httpStatus === 429) {
            return ['flowchat', 'http_429_rate_limit'];
        }
        if ($httpStatus === 404 && str_contains($text, 'FlowChat is disabled')) {
            return ['flowchat', 'flowchat_disabled'];
        }

        if ($type === 'fallback') {
            $reason = str_contains($text, 'pick an order') ? 'flowchat_fallback_pick_order'
                : (str_contains($text, 'couldn\'t understand') ? 'flowchat_fallback_tier' : 'flowchat_fallback');

            return ['flowchat', $reason];
        }
        if ($type === 'confirmation') {
            return ['flowchat', 'flowchat_confirmation_required_before_execution'];
        }
        if ($type === 'message' && str_contains($text, 'Did you mean')) {
            return ['flowchat', 'flowchat_suggest_tier'];
        }
        if ($type === 'message' && str_contains($text, 'Suggestions were recently shown')) {
            return ['flowchat', 'flowchat_suggest_suppressed'];
        }
        if ($httpStatus === 422 && $type === 'error') {
            return ['flowchat', 'flowchat_validator_or_empty_message: '.($text !== '' ? $text : 'http_422')];
        }

        if ($flowlogosParsed === false && ! self::hasUsefulClassifiedIntent($intentDetected)) {
            return ['flowlogos', 'no_structured_parser_output'];
        }
        if (! self::hasUsefulClassifiedIntent($intentDetected)) {
            return ['flowlogos', 'no_classified_intent'];
        }
        if (! $normalizedCreated) {
            return ['conductor', 'normalized_contract_missing_or_unknown_intent'];
        }
        if ($httpStatus !== 422 && ! $reachedKairon) {
            return ['flowchat', 'flowchat_stopped_before_kairon_pipeline'];
        }

        $kr = (string) ($kBlock['reason'] ?? '');
        if ($kr !== '') {
            return ['unknown', 'downstream: '.$kr];
        }

        $dec = (string) ($kBlock['decision'] ?? '');

        return ['unknown', 'downstream_decision:'.$dec];
    }

    private static function stringOrNull(mixed $v): ?string
    {
        if ($v === null) {
            return null;
        }
        $s = trim((string) $v);

        return $s === '' ? null : $s;
    }
}
