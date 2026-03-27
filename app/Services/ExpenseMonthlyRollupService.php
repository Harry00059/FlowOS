<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * FlowChat Phase 9: roll pending employee expenses into expense_reimbursements per month (legacy expense_summary.php).
 */
final class ExpenseMonthlyRollupService
{
    /**
     * @return array{
     *   ok: bool,
     *   skipped: bool,
     *   skip_reason: ?string,
     *   month: string,
     *   start: string,
     *   end: string,
     *   upserted: int,
     *   dry_run: bool,
     *   error?: string
     * }
     */
    public function run(?string $monthYm, bool $dryRun): array
    {
        $ref = $this->resolveMonth($monthYm);
        $month = $ref->format('Y-m');
        $start = $ref->copy()->startOfMonth()->toDateString();
        $end = $ref->copy()->endOfMonth()->toDateString();

        if (! Schema::hasTable('employee_expenses')) {
            return $this->skipResult($month, $start, $end, $dryRun, 'employee_expenses_table_missing');
        }

        if (! Schema::hasColumn('employee_expenses', 'reimbursement_status')) {
            return $this->skipResult($month, $start, $end, $dryRun, 'reimbursement_status_missing');
        }

        if (! Schema::hasTable('expense_reimbursements')) {
            return $this->skipResult($month, $start, $end, $dryRun, 'expense_reimbursements_table_missing');
        }

        try {
            $rows = DB::table('employee_expenses')
                ->selectRaw('employee_id, COALESCE(SUM(amount), 0) AS total')
                ->whereRaw('DATE(created_at) BETWEEN ? AND ?', [$start, $end])
                ->whereRaw("COALESCE(reimbursement_status, 'pending') = ?", ['pending'])
                ->groupBy('employee_id')
                ->havingRaw('COALESCE(SUM(amount), 0) > 0')
                ->get();
        } catch (\Throwable $e) {
            report($e);

            return [
                'ok' => false,
                'skipped' => false,
                'skip_reason' => null,
                'month' => $month,
                'start' => $start,
                'end' => $end,
                'upserted' => 0,
                'dry_run' => $dryRun,
                'error' => $e->getMessage(),
            ];
        }

        $payload = [];
        foreach ($rows as $r) {
            $total = round((float) $r->total, 2);
            if ($total <= 0) {
                continue;
            }
            $payload[] = [
                'employee_id' => (int) $r->employee_id,
                'month' => $month,
                'total_amount' => $total,
                'status' => 'pending',
            ];
        }

        if ($dryRun || $payload === []) {
            return [
                'ok' => true,
                'skipped' => false,
                'skip_reason' => null,
                'month' => $month,
                'start' => $start,
                'end' => $end,
                'upserted' => count($payload),
                'dry_run' => $dryRun,
            ];
        }

        try {
            DB::table('expense_reimbursements')->upsert(
                $payload,
                ['employee_id', 'month'],
                ['total_amount']
            );
        } catch (\Throwable $e) {
            report($e);

            return [
                'ok' => false,
                'skipped' => false,
                'skip_reason' => null,
                'month' => $month,
                'start' => $start,
                'end' => $end,
                'upserted' => 0,
                'dry_run' => false,
                'error' => $e->getMessage(),
            ];
        }

        return [
            'ok' => true,
            'skipped' => false,
            'skip_reason' => null,
            'month' => $month,
            'start' => $start,
            'end' => $end,
            'upserted' => count($payload),
            'dry_run' => false,
        ];
    }

    private function resolveMonth(?string $monthYm): Carbon
    {
        $m = $monthYm !== null ? trim($monthYm) : '';
        if ($m !== '' && preg_match('/^\d{4}-\d{2}$/', $m)) {
            try {
                return Carbon::createFromFormat('Y-m', $m)->startOfMonth();
            } catch (\Throwable) {
                //
            }
        }

        return now()->startOfMonth()->subMonthNoOverflow();
    }

    /**
     * @return array{
     *   ok: bool,
     *   skipped: bool,
     *   skip_reason: ?string,
     *   month: string,
     *   start: string,
     *   end: string,
     *   upserted: int,
     *   dry_run: bool
     * }
     */
    private function skipResult(string $month, string $start, string $end, bool $dryRun, string $reason): array
    {
        return [
            'ok' => true,
            'skipped' => true,
            'skip_reason' => $reason,
            'month' => $month,
            'start' => $start,
            'end' => $end,
            'upserted' => 0,
            'dry_run' => $dryRun,
        ];
    }
}
