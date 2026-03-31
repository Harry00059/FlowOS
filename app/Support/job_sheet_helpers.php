<?php

/**
 * Shared helpers for job sheet (view / edit).
 */

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

if (! function_exists('sst_job_allowed_statuses')) {
    /**
     * @return list<string>
     */
    function sst_job_allowed_statuses(): array
    {
        return ['Pending', 'Diagnosing', 'In Progress', 'Printing', 'Designing', 'Ready', 'On Hold', 'Completed', 'Delivered', 'Cancelled'];
    }
}

if (! function_exists('sst_job_status_workflow')) {
    /**
     * Stages used for progress bar (excludes On Hold + Cancelled).
     *
     * @return list<string>
     */
    function sst_job_status_workflow(): array
    {
        return ['Pending', 'Diagnosing', 'In Progress', 'Ready', 'Completed', 'Delivered'];
    }
}

if (! function_exists('sst_job_qc_auto_seed')) {
    /**
     * @param  array<string, mixed>|stdClass|object  $job
     */
    function sst_job_qc_auto_seed(array|object $job): bool
    {
        $j = is_array($job) ? $job : json_decode(json_encode($job), true);
        if (! is_array($j)) {
            return false;
        }
        $st = (string) ($j['service_type'] ?? '');
        $sc = strtoupper((string) ($j['short_code'] ?? ''));
        if ($sc !== 'GC') {
            return false;
        }
        foreach (['Computer', 'Laptop', 'IT', 'Software', 'Repair', 'Walk-in', 'Networking', 'AMC'] as $k) {
            if (stripos($st, $k) !== false) {
                return true;
            }
        }

        return false;
    }
}

if (! function_exists('sst_job_seed_qc_checklist')) {
    function sst_job_seed_qc_checklist(int $job_id): void
    {
        if (! Schema::hasTable('job_checklist')) {
            return;
        }
        $labelCol = null;
        foreach (['task_label', 'title', 'label'] as $c) {
            if (Schema::hasColumn('job_checklist', $c)) {
                $labelCol = $c;
                break;
            }
        }
        if ($labelCol === null || ! Schema::hasColumn('job_checklist', 'job_id')) {
            return;
        }

        $tasks = [
            'Device powers on / boots',
            'Keyboard & input devices OK',
            'WiFi / network tested',
            'Display & hinges OK',
            'Customer demo / sign-off',
        ];
        $ord = 0;
        foreach ($tasks as $t) {
            $row = [
                'job_id' => $job_id,
                $labelCol => $t,
            ];
            if (Schema::hasColumn('job_checklist', 'sort_order')) {
                $row['sort_order'] = $ord;
            }
            DB::table('job_checklist')->insert($row);
            $ord++;
        }
    }
}

if (! function_exists('sst_job_finance_from_invoices')) {
    /**
     * Payment banner on job views: align with invoice rows when invoices exist.
     * jobs.total_amount can be stale, from an estimate only, or overwritten by the last invoice save.
     *
     * @param  array<string, mixed>  $job
     * @param  array<int, array<string, mixed>>  $job_invoices
     * @return array{total_amount: float, amount_paid: float, balance: float, source: 'invoice'|'job'}
     */
    function sst_job_finance_from_invoices(array $job, array $job_invoices): array
    {
        if ($job_invoices !== []) {
            $sum_total = 0.0;
            $sum_paid = 0.0;
            $sum_bal = 0.0;
            foreach ($job_invoices as $inv) {
                $sum_total += (float) ($inv['final_total'] ?? 0);
                $sum_paid += (float) ($inv['amount_paid'] ?? 0);
                $sum_bal += (float) ($inv['balance'] ?? 0);
            }

            return [
                'total_amount' => $sum_total,
                'amount_paid' => $sum_paid,
                'balance' => max(0, $sum_bal),
                'source' => 'invoice',
            ];
        }

        $ta = (float) ($job['total_amount'] ?? 0);
        $adv = (float) ($job['advance_paid'] ?? 0);
        $paid = $ta > 0 ? min($ta, max(0, $adv)) : max(0, $adv);

        return [
            'total_amount' => $ta,
            'amount_paid' => $paid,
            'balance' => max(0, $ta - $paid),
            'source' => 'job',
        ];
    }
}

if (! function_exists('sst_job_tax_breakdown')) {
    /**
     * @param  array<string, mixed>  $job
     * @param  array<string, mixed>|null  $invoice
     * @return array{base: float, gst: float, total: float, label: string}|null
     */
    function sst_job_tax_breakdown(array $job, ?array $invoice): ?array
    {
        if ($invoice && floatval($invoice['final_total'] ?? 0) > 0) {
            $sub = (float) ($invoice['subtotal'] ?? 0);
            $gst = (float) ($invoice['gst_amount'] ?? 0);
            $ft = (float) ($invoice['final_total'] ?? 0);

            return [
                'base' => $sub,
                'gst' => $gst,
                'total' => $ft,
                'label' => 'From invoice '.($invoice['invoice_number'] ?? ''),
            ];
        }
        $total = (float) ($job['total_amount'] ?? 0);
        if ($total <= 0) {
            return null;
        }
        $gst_type = $job['gst_type'] ?? 'none';
        if ($gst_type === '18_added') {
            $base = round($total / 1.18, 2);
            $gst = round($total - $base, 2);

            return ['base' => $base, 'gst' => $gst, 'total' => $total, 'label' => 'Est. (GST 18% included in job total)'];
        }
        if ($gst_type === '18_deducted') {
            $base = round($total / 1.18, 2);
            $gst = round($total - $base, 2);

            return ['base' => $base, 'gst' => $gst, 'total' => $total, 'label' => 'Est. (18% GST from total)'];
        }

        return ['base' => $total, 'gst' => 0.0, 'total' => $total, 'label' => 'No GST on job total'];
    }
}

if (! function_exists('sst_job_can_edit_sheet')) {
    function sst_job_can_edit_sheet(string $role, int $emp_id, ?int $assigned_to): bool
    {
        if ($role === 'admin' || $role === 'accountant') {
            return true;
        }

        return $assigned_to !== null && (int) $assigned_to === $emp_id;
    }
}

if (! function_exists('sst_touch_job_id')) {
    /**
     * Bump jobs.updated_at so FlowChat job lists (ORDER BY j.updated_at) and dashboards reflect
     * invoice/payment activity on the linked job.
     */
    function sst_touch_job_id(int $job_id): void
    {
        if ($job_id <= 0 || ! Schema::hasTable('jobs') || ! Schema::hasColumn('jobs', 'updated_at')) {
            return;
        }

        DB::table('jobs')->where('id', $job_id)->update(['updated_at' => now()]);
    }
}

if (! function_exists('sst_touch_job_for_invoice_id')) {
    function sst_touch_job_for_invoice_id(int $invoice_id): void
    {
        if ($invoice_id <= 0 || ! Schema::hasTable('invoices') || ! Schema::hasColumn('invoices', 'job_id')) {
            return;
        }

        $jid = (int) (DB::table('invoices')->where('id', $invoice_id)->value('job_id') ?? 0);
        sst_touch_job_id($jid);
    }
}

if (! function_exists('sst_sync_job_total_from_invoices')) {
    /**
     * Set jobs.total_amount to SUM(invoices.final_total) for this job so lists/reports match invoice totals.
     */
    function sst_sync_job_total_from_invoices(int $job_id): void
    {
        if ($job_id <= 0 || ! Schema::hasTable('jobs') || ! Schema::hasTable('invoices')) {
            return;
        }
        if (! Schema::hasColumn('invoices', 'job_id') || ! Schema::hasColumn('invoices', 'final_total')) {
            return;
        }
        if (! Schema::hasColumn('jobs', 'total_amount')) {
            return;
        }

        $q = DB::table('invoices')->where('job_id', $job_id);
        if (Schema::hasColumn('invoices', 'is_deleted')) {
            $q->where(function ($w): void {
                $w->whereNull('is_deleted')->orWhere('is_deleted', 0);
            });
        }
        $sum = (float) ($q->sum('final_total') ?? 0);
        if ($sum <= 0) {
            return;
        }

        $update = ['total_amount' => $sum];
        if (Schema::hasColumn('jobs', 'updated_at')) {
            $update['updated_at'] = now();
        }
        DB::table('jobs')->where('id', $job_id)->update($update);
    }
}

if (! function_exists('sst_sync_job_total_for_invoice')) {
    function sst_sync_job_total_for_invoice(int $invoice_id): void
    {
        if ($invoice_id <= 0 || ! Schema::hasTable('invoices') || ! Schema::hasColumn('invoices', 'job_id')) {
            return;
        }

        $jid = (int) (DB::table('invoices')->where('id', $invoice_id)->value('job_id') ?? 0);
        sst_sync_job_total_from_invoices($jid);
    }
}

if (! function_exists('sst_refresh_jobs_after_invoice')) {
    /**
     * After invoice create/update/delete: reconcile job totals from active invoices and bump jobs.updated_at
     * (FlowChat ordering, dashboards). Pass every job_id affected (e.g. previous + new when job link moves).
     *
     * @param  int  ...$job_ids  Zero values are ignored.
     */
    function sst_refresh_jobs_after_invoice(int ...$job_ids): void
    {
        $seen = [];
        foreach ($job_ids as $id) {
            $jid = (int) $id;
            if ($jid <= 0 || isset($seen[$jid])) {
                continue;
            }
            $seen[$jid] = true;
            sst_sync_job_total_from_invoices($jid);
            sst_touch_job_id($jid);
        }
    }
}
