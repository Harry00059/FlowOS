<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Employee;
use App\Support\Smoke\KaironSmokeScenarios;
use App\Support\Smoke\KaironSmokeTestRunner;
use Illuminate\Console\Command;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\File;
use JsonException;
use RuntimeException;

final class KaironSmokeTest extends Command
{
    protected $signature = 'kairon:smoke-test {--user= : Authenticated employee id (defaults to first employee row)}';

    protected $description = 'Observation: run 30 FlowChat inputs through FlowChatController → full pipeline; write storage/logs/kairon_smoke_test.json';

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
            $this->line('Configure DB_* in .env or run: php artisan kairon:smoke-test with a working database (this command loads a real Employee row).');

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

        $rows = $result['rows'];
        $counts = $result['counts'];
        $nonApprovedInputs = [];
        $duplicateHints = [];
        $driftHints = [];
        $executionWithoutApproval = [];
        $approvedButNoExecution = [];

        foreach ($rows as $row) {
            $input = (string) ($row['input'] ?? '');
            $decision = (string) ($row['kairon']['decision'] ?? 'error');
            if ($decision !== 'approved') {
                $nonApprovedInputs[] = $input;
            }
            if (self::looksLikeDuplicatePayment($row)) {
                $duplicateHints[] = $input;
            }
            if (($row['drift']['result'] ?? '') === 'mismatch') {
                $driftHints[] = $input;
            }
            if (self::executionWithoutKaironApproval($row)) {
                $executionWithoutApproval[] = $input;
            }
            if (self::approvedButNoExecution($row)) {
                $approvedButNoExecution[] = $input;
            }
        }

        $path = storage_path('logs/kairon_smoke_test.json');
        $dir = dirname($path);
        if (! File::isDirectory($dir)) {
            File::makeDirectory($dir, 0755, true);
        }

        try {
            KaironSmokeTestRunner::writeJsonReport($path, $rows);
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
                ['Approved (kairon.decision)', (string) $counts['approved']],
                ['Blocked', (string) $counts['blocked']],
                ['Confirm', (string) $counts['confirm']],
                ['Errors', (string) $counts['errors']],
            ],
        );

        if ($nonApprovedInputs !== []) {
            $this->newLine();
            $this->warn('Inputs where kairon.decision != approved (review JSON):');
            foreach (array_slice($nonApprovedInputs, 0, 25) as $line) {
                $this->line(' · '.$line);
            }
            if (count($nonApprovedInputs) > 25) {
                $this->line(' … and '.(count($nonApprovedInputs) - 25).' more.');
            }
        }

        if ($duplicateHints !== []) {
            $this->newLine();
            $this->warn('Possible duplicate-payment signals in output:');
            foreach ($duplicateHints as $line) {
                $this->line(' · '.$line);
            }
        }

        if ($driftHints !== []) {
            $this->newLine();
            $this->warn('Drift mismatch signals:');
            foreach ($driftHints as $line) {
                $this->line(' · '.$line);
            }
        }

        if ($executionWithoutApproval !== []) {
            $this->newLine();
            $this->error('FLAG: possible execution side-effects without Kairon approval (review final_state vs kairon):');
            foreach ($executionWithoutApproval as $line) {
                $this->line(' · '.$line);
            }
        }

        if ($approvedButNoExecution !== []) {
            $this->newLine();
            $this->warn('FLAG approved_but_no_execution (kairon approved, final_state unchanged — inspect JSON):');
            foreach ($approvedButNoExecution as $line) {
                $this->line(' · '.$line);
            }
        }

        return self::SUCCESS;
    }

    /**
     * Heuristic: Kairon approved path but response shows no status/payment mutation cues.
     *
     * @param  array<string, mixed>  $row
     */
    private static function approvedButNoExecution(array $row): bool
    {
        $decision = (string) ($row['kairon']['decision'] ?? '');
        if ($decision !== 'approved') {
            return false;
        }

        $final = isset($row['final_state']) && is_array($row['final_state']) ? $row['final_state'] : [];
        $statusChanged = ! empty($final['status_changed']);
        $paymentApplied = ! empty($final['payment_applied']);

        return ! $statusChanged && ! $paymentApplied;
    }

    /**
     * Heuristic: domain-visible mutation signals while Kairon decision was not approved.
     *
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

    /**
     * @param  array<string, mixed>  $row
     */
    private static function looksLikeDuplicatePayment(array $row): bool
    {
        $blob = json_encode($row, JSON_UNESCAPED_UNICODE);

        return is_string($blob)
            && stripos($blob, 'duplicate') !== false
            && stripos($blob, 'payment') !== false;
    }
}
