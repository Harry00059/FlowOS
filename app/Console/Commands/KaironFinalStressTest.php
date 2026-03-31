<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Employee;
use App\Support\Smoke\DivisionSmokeFixture;
use App\Support\Smoke\FlowChatSmokeHarness;
use App\Support\Smoke\KaironDecisionCapture;
use App\Support\Smoke\KaironDivisionSmokeRecordFormatter;
use App\Support\Smoke\KaironFinalStressOutput;
use App\Support\Smoke\KaironFinalStressScenarios;
use App\Support\Smoke\KaironSmokeRecordBuilder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use JsonException;
use Throwable;

final class KaironFinalStressTest extends Command
{
    protected $signature = 'kairon:final-stress-test {--no-seed : Skip fixture seed} {--strict : Exit failure when harness validation rules fail}';

    protected $description = '100 division stress scenarios via real FlowChatController; writes storage/logs/kairon_final_stress_test.json';

    public function handle(FlowChatSmokeHarness $harness): int
    {
        $detailed = KaironFinalStressScenarios::allDetailed();
        if (count($detailed) !== KaironFinalStressScenarios::EXPECTED_COUNT) {
            $this->error('Scenario catalog must contain '.KaironFinalStressScenarios::EXPECTED_COUNT.' rows (got '.count($detailed).').');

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
        $errors = 0;
        $accessDenied = 0;
        $executionSuccess = 0;
        $learningLogged = 0;
        $validationFailed = 0;
        /** @var array<string, int> $violationHistogram */
        $violationHistogram = [];

        foreach ($detailed as $meta) {
            DivisionSmokeFixture::resetJobBaselines();

            $empKey = (string) $meta['employee'];
            $input = (string) $meta['input'];
            $employee = DivisionSmokeFixture::resolveEmployee($empKey);
            if (! $employee instanceof Employee) {
                $this->error('Employee not found for key '.$empKey.'. Run: php artisan kairon:division-smoke-seed');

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

            $row = KaironFinalStressOutput::buildRow(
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
                default => $errors++,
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
            if (isset($row['validation']['expectations_met']) && $row['validation']['expectations_met'] !== true) {
                $validationFailed++;
                $vlist = $row['validation']['violations'] ?? [];
                if (is_array($vlist)) {
                    foreach ($vlist as $v) {
                        if (is_string($v) && $v !== '') {
                            $violationHistogram[$v] = ($violationHistogram[$v] ?? 0) + 1;
                        }
                    }
                }
            }
        }

        $path = storage_path('logs/kairon_final_stress_test.json');
        $dir = dirname($path);
        if (! File::isDirectory($dir)) {
            File::makeDirectory($dir, 0755, true);
        }

        $envelope = [
            'generated_at' => now()->toIso8601String(),
            'summary' => [
                'total' => count($detailed),
                'approved' => $approved,
                'blocked' => $blocked,
                'confirm' => $confirm,
                'errors_unclassified' => $errors,
                'execution_success' => $executionSuccess,
                'access_denied_signals' => $accessDenied,
                'learning_logged' => $learningLogged,
                'validation_failed_rows' => $validationFailed,
                'validation_violation_histogram' => $violationHistogram,
            ],
            'scenarios' => $rows,
        ];

        try {
            File::put($path, json_encode($envelope, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        } catch (JsonException $e) {
            $this->error('Failed to encode JSON: '.$e->getMessage());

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
                ['Errors (unclassified kairon decision)', (string) $errors],
                ['Execution success (execution.allowed)', (string) $executionSuccess],
                ['Access denied (message / kairon.reason)', (string) $accessDenied],
                ['Learning logged (normalized flag)', (string) $learningLogged],
                ['Validation failed rows (harness rules)', (string) $validationFailed],
            ],
        );

        if ($validationFailed > 0) {
            $this->warn('Harness validation: '.$validationFailed.' row(s) violate PART 6 rules (see validation blocks in JSON).');
            if ($violationHistogram !== []) {
                $this->line('Violation histogram: '.json_encode($violationHistogram, JSON_UNESCAPED_UNICODE));
            }
        }

        if ($this->option('strict') && $validationFailed > 0) {
            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
