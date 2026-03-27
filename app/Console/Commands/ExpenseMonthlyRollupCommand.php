<?php

namespace App\Console\Commands;

use App\Services\ExpenseMonthlyRollupService;
use Illuminate\Console\Command;

/**
 * Roll up employee expenses into monthly reimbursement rows (FlowChat Phase 9).
 * Legacy: sst_test/cron/expense_summary.php — schedule: 30 6 1 * * php artisan expenses:rollup-monthly
 */
class ExpenseMonthlyRollupCommand extends Command
{
    protected $signature = 'expenses:rollup-monthly
                            {--month= : Target calendar month (Y-m), default previous month}
                            {--dry-run : Compute totals without writing expense_reimbursements}';

    protected $description = 'Aggregate pending employee_expenses into expense_reimbursements for a calendar month';

    public function handle(ExpenseMonthlyRollupService $service): int
    {
        $monthOpt = $this->option('month');
        $monthStr = is_string($monthOpt) && $monthOpt !== '' ? $monthOpt : null;
        $dry = (bool) $this->option('dry-run');

        $result = $service->run($monthStr, $dry);

        $logLine = sprintf(
            "[%s] expense rollup: month=%s range=%s..%s upserted=%d dry_run=%s skipped=%s reason=%s err=%s\n",
            now()->toIso8601String(),
            $result['month'],
            $result['start'],
            $result['end'],
            $result['upserted'],
            $dry ? 'yes' : 'no',
            ($result['skipped'] ?? false) ? 'yes' : 'no',
            $result['skip_reason'] ?? '',
            $result['error'] ?? ''
        );
        file_put_contents(storage_path('logs/expense_summary.log'), $logLine, FILE_APPEND);

        if (! ($result['ok'] ?? false)) {
            $this->error('Rollup failed: '.($result['error'] ?? 'unknown error'));

            return self::FAILURE;
        }

        if ($result['skipped'] ?? false) {
            $this->warn('Skipped: '.($result['skip_reason'] ?? 'unknown'));

            return self::SUCCESS;
        }

        $this->info(trim($logLine));

        return self::SUCCESS;
    }
}
