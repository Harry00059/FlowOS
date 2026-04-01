<?php

declare(strict_types=1);

namespace App\Support\Smoke;

use App\Models\Employee;
use JsonException;
use RuntimeException;
use Throwable;

/**
 * Shared 30-scenario FlowChat smoke execution + aggregate stats for kairon:smoke-test and flow:auto-smoke-test.
 */
final class KaironSmokeTestRunner
{
    public function __construct(
        private readonly FlowChatSmokeHarness $harness,
    ) {}

    /**
     * @return array{
     *   rows: list<array<string, mixed>>,
     *   counts: array{approved:int, blocked:int, confirm:int, errors:int},
     *   learning_logged: int,
     *   violations: list<string>,
     *   critical_violation_count: int,
     *   block_unknown_intent_count: int,
     * }
     */
    public function run(?Employee $employee = null): array
    {
        if (! app()->runningInConsole()) {
            throw new RuntimeException('KaironSmokeTestRunner may only be used from the Artisan console.');
        }

        $scenarios = KaironSmokeScenarios::all();
        if ($employee === null) {
            $employee = Employee::query()->first();
        }
        if (! $employee instanceof Employee) {
            throw new RuntimeException('No employee found for smoke runner.');
        }

        $capture = KaironDecisionCapture::instance();
        $rows = [];
        $counts = [
            'approved' => 0,
            'blocked' => 0,
            'confirm' => 0,
            'errors' => 0,
        ];
        $learningLogged = 0;
        $violations = [];
        $criticalViolationCount = 0;
        $blockUnknownIntentCount = 0;

        foreach ($scenarios as $input) {
            $capture->reset();
            $errorsLocal = [];
            $started = hrtime(true);
            $run = null;
            try {
                $run = $this->harness->runMessage($employee, $input);
            } catch (Throwable $e) {
                $errorsLocal[] = ['class' => $e::class, 'message' => $e->getMessage()];
                $run = [
                    'payload' => [],
                    'http_status' => 500,
                    'raw_body' => '',
                    'throwable' => $e,
                ];
            }
            $durationMs = (hrtime(true) - $started) / 1_000_000;

            if (! is_array($run)) {
                $errorsLocal[] = ['class' => 'logic', 'message' => 'Harness returned no result'];
                $run = ['payload' => [], 'http_status' => 500, 'raw_body' => '', 'throwable' => null];
            }

            try {
                $row = KaironSmokeRecordBuilder::build(
                    $input,
                    $run['payload'],
                    (int) $run['http_status'],
                    $run['throwable'] ?? null,
                    $capture->all(),
                    (float) $durationMs,
                    $errorsLocal,
                );
            } catch (Throwable $e) {
                $row = [
                    'input' => $input,
                    'flowlogos' => ['intent' => null, 'confidence' => null, 'flags' => [], 'unknown_tokens' => []],
                    'iona' => ['warn' => null, 'confidence' => null, 'suggestions' => []],
                    'kairon' => ['decision' => 'error', 'reason' => $e->getMessage(), 'decision_id' => null, 'rate_limited' => false],
                    'entity_resolution' => ['attempted' => false, 'resolved' => false, 'job_id' => null],
                    'flowchat_control' => ['blocked' => false, 'passed_to_kairon' => false, 'reason' => 'smoke_record_builder_exception'],
                    'requires_confirmation' => false,
                    'pipeline_debug' => [
                        'flowlogos_parsed' => false,
                        'intent_detected' => null,
                        'confidence' => null,
                        'normalized_created' => false,
                        'normalized_type' => null,
                        'execution_eligible' => false,
                        'blocked_stage' => 'unknown',
                        'blocked_reason' => 'smoke_record_builder_exception',
                    ],
                    'execution' => ['attempted' => false, 'allowed' => false, 'blocked_by_seal' => false],
                    'idempotency' => ['key' => null, 'status' => 'none'],
                    'drift' => ['checked' => false, 'result' => 'skipped'],
                    'final_state' => ['status_changed' => false, 'payment_applied' => false],
                    'errors' => [['class' => $e::class, 'message' => $e->getMessage()]],
                    'duration_ms' => (int) round($durationMs),
                ];
            }

            $rows[] = $row;
            $decision = (string) ($row['kairon']['decision'] ?? 'error');
            if (isset($counts[$decision])) {
                $counts[$decision]++;
            } else {
                $counts['errors']++;
            }

            if (($row['learning_logged'] ?? false) === true) {
                $learningLogged++;
            }

            $reason = strtoupper((string) ($row['kairon']['reason'] ?? ''));
            if (str_contains($reason, 'BLOCK_UNKNOWN_INTENT')) {
                $blockUnknownIntentCount++;
            }

            $http = (int) ($row['http_status'] ?? 0);
            if ($http >= 500) {
                $violations[] = "http>=500: {$input}";
                $criticalViolationCount++;
            }
            $errs = $row['errors'] ?? [];
            if (is_array($errs) && $errs !== []) {
                $violations[] = "errors: {$input}";
                $criticalViolationCount++;
            }
            if (self::executionWithoutKaironApproval($row)) {
                $violations[] = 'execution_without_kairon_approval: '.$input;
                $criticalViolationCount++;
            }
        }

        return [
            'rows' => $rows,
            'counts' => $counts,
            'learning_logged' => $learningLogged,
            'violations' => $violations,
            'critical_violation_count' => $criticalViolationCount,
            'block_unknown_intent_count' => $blockUnknownIntentCount,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     *
     * @throws JsonException
     */
    public static function writeJsonReport(string $path, array $rows): void
    {
        if (! app()->runningInConsole()) {
            throw new RuntimeException('KaironSmokeTestRunner::writeJsonReport may only be called from the Artisan console.');
        }

        $dir = dirname($path);
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        file_put_contents($path, json_encode($rows, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private static function executionWithoutKaironApproval(array $row): bool
    {
        $decision = (string) ($row['kairon']['decision'] ?? '');
        if ($decision === 'approved') {
            return false;
        }

        $final = isset($row['final_state']) && is_array($row['final_state']) ? $row['final_state'] : [];
        $statusChanged = ! empty($final['status_changed']);
        $paymentApplied = ! empty($final['payment_applied']);

        return $statusChanged || $paymentApplied;
    }
}
