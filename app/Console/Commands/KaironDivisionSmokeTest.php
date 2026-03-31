<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Employee;
use App\Support\Smoke\DivisionSmokeFixture;
use App\Support\Smoke\FlowChatSmokeHarness;
use App\Support\Smoke\KaironDecisionCapture;
use App\Support\Smoke\KaironDivisionSmokeRecordFormatter;
use App\Support\Smoke\KaironDivisionSmokeScenarios;
use App\Support\Smoke\KaironSmokeRecordBuilder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use JsonException;
use Throwable;

final class KaironDivisionSmokeTest extends Command
{
    protected $signature = 'kairon:division-smoke-test {--no-seed : Do not re-run fixtures before executing scenarios}';

    protected $description = 'Run 50 division-aware FlowChat scenarios; write storage/logs/kairon_division_smoke_test.json';

    public function handle(FlowChatSmokeHarness $harness): int
    {
        $scenarios = KaironDivisionSmokeScenarios::all();
        if (count($scenarios) !== 50) {
            $this->error('Scenario catalog must contain exactly 50 rows (got '.count($scenarios).').');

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

        foreach ($scenarios as [$empKey, $input]) {
            DivisionSmokeFixture::resetJobBaselines();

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
                ];
            }

            $row = KaironDivisionSmokeRecordFormatter::format($empKey, $employee, $input, $builderRow);
            $rows[] = $row;

            $decision = (string) ($row['kairon']['decision'] ?? 'error');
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
            $kReason = (string) ($row['kairon']['reason'] ?? '');
            if (KaironDivisionSmokeRecordFormatter::isAccessDeniedMessage($respText)
                || KaironDivisionSmokeRecordFormatter::isAccessDeniedMessage($kReason)) {
                $accessDenied++;
            }

            if (! empty($row['execution']['allowed'])) {
                $executionSuccess++;
            }
        }

        $path = storage_path('logs/kairon_division_smoke_test.json');
        $dir = dirname($path);
        if (! File::isDirectory($dir)) {
            File::makeDirectory($dir, 0755, true);
        }

        try {
            File::put($path, json_encode($rows, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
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
                ['Total scenarios', (string) count($scenarios)],
                ['Approved (kairon.decision)', (string) $approved],
                ['Blocked', (string) $blocked],
                ['Confirm', (string) $confirm],
                ['Errors (unclassified decision)', (string) $errors],
                ['Access denied (message or kairon.reason)', (string) $accessDenied],
                ['Execution success (execution.allowed)', (string) $executionSuccess],
            ],
        );

        return self::SUCCESS;
    }
}
