<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Employee;
use App\Support\Smoke\DivisionSmokeFixture;
use App\Support\Smoke\FlowChatSmokeHarness;
use App\Support\Smoke\KaironDecisionCapture;
use App\Support\Smoke\KaironDivisionSmokeRecordFormatter;
use App\Support\Smoke\KaironFinalProductionOutput;
use App\Support\Smoke\KaironFinalProductionScenarios;
use App\Support\Smoke\KaironSmokeRecordBuilder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use JsonException;
use Throwable;

/**
 * Observability-only final production mix + learning-pressure rows; does not alter FlowChat/Kairon behavior.
 */
final class KaironFinalProductionTest extends Command
{
    protected $signature = 'kairon:final-production-test {--no-seed : Skip fixture seed} {--strict : Exit failure on validation, critical violations, no learning, or HTTP 5xx}';

    protected $description = '142 production-mix + learning-pressure FlowChat scenarios; writes storage/logs/kairon_final_production_test.json';

    public function handle(FlowChatSmokeHarness $harness): int
    {
        try {
            $detailed = KaironFinalProductionScenarios::allDetailed();
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        if (count($detailed) !== KaironFinalProductionScenarios::EXPECTED_COUNT) {
            $this->error('Catalog must have '.KaironFinalProductionScenarios::EXPECTED_COUNT.' rows (got '.count($detailed).').');

            return self::FAILURE;
        }

        if (! $this->option('no-seed')) {
            try {
                DivisionSmokeFixture::seed();
            } catch (Throwable $e) {
                $this->error('Seed failed: '.$e->getMessage());

                return self::FAILURE;
            }
        }

        $capture = KaironDecisionCapture::instance();
        $rows = [];
        $approved = 0;
        $blocked = 0;
        $confirm = 0;
        $errorsDecision = 0;
        $accessDenied = 0;
        $executionSuccess = 0;
        $learningLogged = 0;
        $httpErrors = 0;
        $validationFailed = 0;
        $criticalFailed = 0;

        foreach ($detailed as $meta) {
            DivisionSmokeFixture::resetJobBaselines();

            $empKey = (string) $meta['employee'];
            $input = (string) $meta['input'];
            $employee = DivisionSmokeFixture::resolveEmployee($empKey);
            if (! $employee instanceof Employee) {
                $this->error('Employee not found: '.$empKey.' (run php artisan kairon:division-smoke-seed)');

                return self::FAILURE;
            }

            $capture->reset();
            $errorsLocal = [];
            $started = hrtime(true);
            $run = null;
            try {
                $run = $harness->runMessage($employee, $input);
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
                $builderRow = KaironSmokeRecordBuilder::build(
                    $input,
                    $run['payload'],
                    (int) $run['http_status'],
                    $run['throwable'] ?? null,
                    $capture->all(),
                    (float) $durationMs,
                    $errorsLocal,
                );
            } catch (Throwable $e) {
                $builderRow = [
                    'input' => $input,
                    'flowchat_control' => ['blocked' => true, 'passed_to_kairon' => false, 'reason' => 'record_builder_failed'],
                    'entity_resolution' => ['attempted' => false, 'resolved' => false, 'job_id' => null],
                    'kairon' => ['decision' => 'error', 'reason' => $e->getMessage(), 'decision_id' => null, 'rate_limited' => false],
                    'execution' => ['attempted' => false, 'allowed' => false, 'blocked_by_seal' => false],
                    'final_state' => ['status_changed' => false, 'payment_applied' => false],
                    'errors' => [['class' => $e::class, 'message' => $e->getMessage()]],
                    'duration_ms' => (int) round($durationMs),
                ];
            }

            $row = KaironFinalProductionOutput::buildRow(
                $employee,
                $empKey,
                [
                    'index' => (int) $meta['index'],
                    'category' => (string) $meta['category'],
                    'input' => $input,
                ],
                $builderRow,
                $run['payload'],
                (int) $run['http_status'],
            );
            $rows[] = $row;

            $decision = strtolower(trim((string) ($row['kairon']['decision'] ?? 'error')));
            match ($decision) {
                'approved' => $approved++,
                'blocked' => $blocked++,
                'confirm' => $confirm++,
                default => $errorsDecision++,
            };

            $respText = '';
            if (isset($run['payload']['text']) && is_string($run['payload']['text'])) {
                $respText = $run['payload']['text'];
            }
            if (KaironDivisionSmokeRecordFormatter::isAccessDeniedMessage($respText)
                || KaironDivisionSmokeRecordFormatter::isAccessDeniedMessage((string) ($row['kairon']['reason'] ?? ''))) {
                $accessDenied++;
            }

            if (! empty($row['execution']['allowed'])) {
                $executionSuccess++;
            }
            if (($row['learning_logged'] ?? false) === true) {
                $learningLogged++;
            }
            if ((int) ($row['http_status'] ?? 0) >= 500) {
                $httpErrors++;
            }

            $v = $row['validation'] ?? [];
            if (isset($v['expectations_met']) && $v['expectations_met'] !== true) {
                $validationFailed++;
            }
            if (! empty($v['critical'])) {
                $criticalFailed++;
            }
        }

        $path = storage_path('logs/kairon_final_production_test.json');
        if (! File::isDirectory(dirname($path))) {
            File::makeDirectory(dirname($path), 0755, true);
        }

        $suiteLearningOk = $learningLogged > 0;
        $envelope = [
            'generated_at' => now()->toIso8601String(),
            'summary' => [
                'total' => count($detailed),
                'approved' => $approved,
                'blocked' => $blocked,
                'confirm' => $confirm,
                'errors_unclassified_decision' => $errorsDecision,
                'execution_success' => $executionSuccess,
                'access_denied_signals' => $accessDenied,
                'learning_logged_rows' => $learningLogged,
                'http_5xx' => $httpErrors,
                'validation_failed_rows' => $validationFailed,
                'critical_violation_rows' => $criticalFailed,
                'suite_learning_logged_nonzero' => $suiteLearningOk,
            ],
            'scenarios' => $rows,
        ];

        try {
            File::put($path, json_encode($envelope, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        } catch (JsonException $e) {
            $this->error('JSON encode failed: '.$e->getMessage());

            return self::FAILURE;
        }

        $this->newLine();
        $this->info('Written: '.$path);
        $this->newLine();
        $this->table(
            ['Summary', 'Count'],
            [
                ['Total', (string) count($detailed)],
                ['Approved (kairon.decision)', (string) $approved],
                ['Blocked', (string) $blocked],
                ['Confirm', (string) $confirm],
                ['Errors (unclassified kairon decision)', (string) $errorsDecision],
                ['Execution success (execution.allowed)', (string) $executionSuccess],
                ['Access denied (message / reason)', (string) $accessDenied],
                ['Learning logged (rows)', (string) $learningLogged],
                ['HTTP 5xx', (string) $httpErrors],
                ['Validation failed rows', (string) $validationFailed],
                ['Critical violation rows', (string) $criticalFailed],
            ],
        );

        if (! $suiteLearningOk) {
            $this->warn('PART 6: no row logged learning (learning_logged). Unknown-phrase capture may be inactive for this run.');
        }

        if ($criticalFailed > 0) {
            $this->error('Critical harness violations: '.$criticalFailed);
        }

        if ($this->option('strict') && ($criticalFailed > 0 || ! $suiteLearningOk || $httpErrors > 0)) {
            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
