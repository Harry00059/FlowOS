<?php

declare(strict_types=1);

namespace App\Services\Flow;

use App\Console\Commands\FlowLearningCycleCommand;
use App\Support\Smoke\KaironSmokeTestRunner;
use Illuminate\Support\Facades\File;
use JsonException;
use RuntimeException;
use Throwable;

/**
 * Console-only: after DB learning thresholds → UPDATE aliases → SMOKE → VERIFY → accept or rollback.
 * Not part of HTTP FlowChat; use {@see FlowLearningCycleCommand}.
 */
final class FlowLearningCycle
{
    private const CYCLE_LOG = 'logs/flow_learning_cycle.json';

    public function __construct(
        private readonly LearningAutoMapper $learningAutoMapper,
        private readonly KaironSmokeTestRunner $smokeTestRunner,
    ) {}

    /**
     * Console only: promote safe aliases, run smoke harness, rollback on critical failures.
     * Invoke via {@see FlowLearningCycleCommand}; never from HTTP.
     */
    public function runPromoteAndVerify(): void
    {
        if (! app()->runningInConsole()) {
            return;
        }

        try {
            $promotion = $this->learningAutoMapper->runPromotionCycle();
        } catch (Throwable) {
            return;
        }

        $newMappings = $promotion['new_mappings'] ?? [];
        if ($newMappings === []) {
            return;
        }

        $prev = $this->readPreviousCycle();

        try {
            $smoke = $this->smokeTestRunner->run();
        } catch (RuntimeException) {
            $this->learningAutoMapper->rollbackFromBackup();
            $this->writeCycleLog([
                'new_mappings' => $newMappings,
                'auto_learned' => true,
                'smoke_test' => [
                    'approved' => 0,
                    'blocked' => 0,
                    'learning_logged' => 0,
                    'violations' => 0,
                ],
                'status' => 'rolled_back',
                'note' => 'smoke_runner_no_employee',
            ]);

            return;
        } catch (Throwable $e) {
            $this->learningAutoMapper->rollbackFromBackup();
            $this->writeCycleLog([
                'new_mappings' => $newMappings,
                'auto_learned' => true,
                'smoke_test' => [
                    'approved' => 0,
                    'blocked' => 0,
                    'learning_logged' => 0,
                    'violations' => 0,
                ],
                'status' => 'rolled_back',
                'note' => $e->getMessage(),
            ]);

            return;
        }

        $rows = $smoke['rows'] ?? [];
        try {
            KaironSmokeTestRunner::writeJsonReport(storage_path('logs/kairon_smoke_test.json'), $rows);
        } catch (Throwable) {
            // observability only
        }

        $approved = (int) ($smoke['counts']['approved'] ?? 0);
        $blocked = (int) ($smoke['counts']['blocked'] ?? 0);
        $learningLogged = (int) ($smoke['learning_logged'] ?? 0);
        $violationList = $smoke['violations'] ?? [];
        $violationCount = count($violationList);
        $critical = (int) ($smoke['critical_violation_count'] ?? 0);
        $blockUnknown = (int) ($smoke['block_unknown_intent_count'] ?? 0);

        $prevApproved = is_array($prev) ? (int) ($prev['smoke_test']['approved'] ?? 0) : null;
        $prevBlockUnknown = is_array($prev) ? (int) ($prev['smoke_test']['block_unknown_intent'] ?? 0) : null;

        $regressionApproved = $prevApproved !== null && $approved < $prevApproved;
        $blockUnknownUp = $prevBlockUnknown !== null && $blockUnknown > $prevBlockUnknown;

        $status = 'passed';
        if ($critical > 0) {
            $this->learningAutoMapper->rollbackFromBackup();
            $status = 'rolled_back';
        } elseif ($regressionApproved || $blockUnknownUp) {
            $status = 'failed';
        }

        $this->writeCycleLog([
            'new_mappings' => $newMappings,
            'auto_learned' => true,
            'smoke_test' => [
                'approved' => $approved,
                'blocked' => $blocked,
                'learning_logged' => $learningLogged,
                'violations' => $violationCount,
                'block_unknown_intent' => $blockUnknown,
            ],
            'flags' => [
                'regression_approved_drop' => $regressionApproved,
                'block_unknown_intent_increased' => $blockUnknownUp,
            ],
            'status' => $status,
            'violation_samples' => array_values(array_slice($violationList, 0, 12)),
        ]);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function readPreviousCycle(): ?array
    {
        $path = storage_path(self::CYCLE_LOG);
        if (! File::exists($path)) {
            return null;
        }
        try {
            $raw = File::get($path);
            $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            return null;
        }

        return is_array($decoded) ? $decoded : null;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function writeCycleLog(array $payload): void
    {
        $path = storage_path(self::CYCLE_LOG);
        $dir = dirname($path);
        if (! File::isDirectory($dir)) {
            File::makeDirectory($dir, 0755, true);
        }

        try {
            $json = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return;
        }
        File::put($path, $json);
    }
}
