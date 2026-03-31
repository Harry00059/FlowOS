<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Employee;
use App\Support\Smoke\KaironSmokeScenarios;
use App\Support\Smoke\KaironSmokeTestRunner;
use Illuminate\Console\Command;
use Illuminate\Database\QueryException;
use JsonException;
use RuntimeException;

final class FlowAutoSmokeTest extends Command
{
    protected $signature = 'flow:auto-smoke-test {--user= : Authenticated employee id (defaults to first employee row)}';

    protected $description = 'Runs 30 FlowChat smoke scenarios; summarizes approved/blocked/learning/violations (integration with learning cycle).';

    public function handle(KaironSmokeTestRunner $runner): int
    {
        $scenarios = KaironSmokeScenarios::all();
        if (count($scenarios) !== 30) {
            $this->error('Scenario catalog must contain exactly 30 inputs (got '.count($scenarios).').');

            return self::FAILURE;
        }

        try {
            $userOpt = $this->option('user');
            $employee = null;
            if ($userOpt !== null && trim((string) $userOpt) !== '') {
                $employee = Employee::query()->find((int) $userOpt);
            }
            if (! $employee instanceof Employee) {
                $employee = Employee::query()->first();
            }
        } catch (QueryException $e) {
            $this->error('Database unreachable: '.$e->getMessage());

            return self::FAILURE;
        }

        if (! $employee instanceof Employee) {
            $this->error('No employee found. Seed the employees table or pass --user=<id>.');

            return self::FAILURE;
        }

        $this->info(sprintf('Using employee id %d (%s).', (int) $employee->id, (string) ($employee->name ?? $employee->username ?? 'unknown')));

        try {
            $result = $runner->run($employee);
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        try {
            KaironSmokeTestRunner::writeJsonReport(storage_path('logs/kairon_smoke_test.json'), $result['rows']);
        } catch (JsonException $e) {
            $this->error('Failed to write smoke JSON: '.$e->getMessage());

            return self::FAILURE;
        }

        $counts = $result['counts'];
        $violations = $result['violations'];
        $critical = (int) ($result['critical_violation_count'] ?? 0);
        $blockUnknown = (int) ($result['block_unknown_intent_count'] ?? 0);

        $this->newLine();
        $this->info('Written: '.storage_path('logs/kairon_smoke_test.json'));
        $this->newLine();
        $this->table(
            ['Metric', 'Count'],
            [
                ['Approved (kairon.decision)', (string) $counts['approved']],
                ['Blocked', (string) $counts['blocked']],
                ['Confirm', (string) $counts['confirm']],
                ['Errors', (string) $counts['errors']],
                ['Learning logged rows', (string) ($result['learning_logged'] ?? 0)],
                ['BLOCK_UNKNOWN_INTENT rows', (string) $blockUnknown],
                ['Violation signals', (string) count($violations)],
                ['Critical violation signals', (string) $critical],
            ],
        );

        if ($violations !== []) {
            $this->newLine();
            $this->warn('Violation samples:');
            foreach (array_slice($violations, 0, 15) as $line) {
                $this->line(' · '.$line);
            }
            if (count($violations) > 15) {
                $this->line(' … and '.(count($violations) - 15).' more.');
            }
        }

        return self::SUCCESS;
    }
}
