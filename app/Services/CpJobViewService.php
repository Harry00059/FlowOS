<?php

declare(strict_types=1);

namespace App\Services;

use App\Http\Controllers\InvoiceListController;
use App\Models\Employee;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * CP (Cards & Printing) job sheet: data load + actions (legacy view_cp.php).
 */
final class CpJobViewService
{
    /** @var array<string, string> */
    public const PHASE_TAGS = [
        '' => '— No Phase —',
        'Awaiting Deposit' => '💰 Awaiting Deposit',
        'Design in Progress' => '🎨 Design in Progress',
        'Awaiting Customer Approval' => '⏳ Awaiting Approval',
        'Approved - Sent to Press' => '🖨️ Sent to Press',
        'Printing in Progress' => '⚙️ Printing in Progress',
        'Finishing / Binding' => '✂️ Finishing / Binding',
        'Ready for Delivery' => '📦 Ready for Delivery',
        'Out for Delivery' => '🚚 Out for Delivery',
        'Delivered' => '✅ Delivered',
    ];

    /** @var list<string> */
    public const ALLOWED_STATUSES = [
        'Pending', 'In Progress', 'Ready', 'On Hold', 'Completed', 'Delivered', 'Cancelled',
    ];

    /** @var list<string> */
    public const WORKFLOW = ['Pending', 'In Progress', 'Ready', 'Completed', 'Delivered'];

    /** @var list<string> */
    private const PAYMENT_MODES = ['cash', 'gpay', 'gpay_sir', 'credit', 'neft', 'n_a'];

    /** @var list<string> */
    private const PAYMENT_TYPES = ['full', 'partial', 'advance'];

    public function loadJob(int $jobId): ?object
    {
        if (! Schema::hasTable('jobs')) {
            return null;
        }

        $select = [
            'j.*',
            'c.name as customer_name',
            'c.mobile',
        ];
        if (Schema::hasColumn('customers', 'mobile2')) {
            $select[] = 'c.mobile2';
        } else {
            $select[] = DB::raw('NULL as mobile2');
        }
        if (Schema::hasColumn('customers', 'area')) {
            $select[] = 'c.area';
        } else {
            $select[] = DB::raw('NULL as area');
        }
        if (Schema::hasColumn('customers', 'address')) {
            $select[] = 'c.address';
        } else {
            $select[] = DB::raw('NULL as address');
        }
        if (Schema::hasColumn('customers', 'site_type')) {
            $select[] = 'c.site_type';
        } else {
            $select[] = DB::raw('NULL as site_type');
        }
        $select[] = 'd.name as division_name';
        $select[] = 'd.short_code';
        $select[] = 'e.name as assigned_name';
        $select[] = 'cr.name as created_by_name';

        return DB::table('jobs as j')
            ->leftJoin('customers as c', 'c.id', '=', 'j.customer_id')
            ->leftJoin('divisions as d', 'd.id', '=', 'j.division_id')
            ->leftJoin('employees as e', 'e.id', '=', 'j.assigned_to')
            ->leftJoin('employees as cr', 'cr.id', '=', 'j.created_by')
            ->where('j.id', $jobId)
            ->select($select)
            ->first();
    }

    public function isCpJob(?object $job): bool
    {
        if ($job === null) {
            return false;
        }

        return strtoupper(trim((string) ($job->short_code ?? ''))) === 'CP';
    }

    public function userCanView(?object $job, Employee $user): bool
    {
        if ($job === null || ! $this->isCpJob($job)) {
            return false;
        }

        $role = strtolower(trim((string) ($user->role ?? '')));
        if (in_array($role, ['admin', 'accountant'], true)) {
            return true;
        }

        $empId = (int) $user->id;
        $assigned = isset($job->assigned_to) ? (int) $job->assigned_to : null;

        return $assigned !== null && $assigned === $empId;
    }

    /**
     * @return array{proofs: list<object>, timeline: list<object>}
     */
    public function loadTimelineSplit(int $jobId): array
    {
        if (! Schema::hasTable('job_timeline')) {
            return ['proofs' => [], 'timeline' => []];
        }

        $rows = DB::table('job_timeline as t')
            ->leftJoin('employees as e', 'e.id', '=', 't.employee_id')
            ->where('t.job_id', $jobId)
            ->select(['t.*', 'e.name as emp_name'])
            ->orderByDesc('t.created_at')
            ->get();

        $proofs = [];
        $timeline = [];
        foreach ($rows as $row) {
            if (($row->entry_type ?? '') === 'proof') {
                $proofs[] = $row;
            } else {
                $timeline[] = $row;
            }
        }

        return ['proofs' => $proofs, 'timeline' => $timeline];
    }

    public function loadPrintQuotation(int $jobId): ?object
    {
        if (! Schema::hasTable('cp_other_printing_quotations')) {
            return null;
        }

        return DB::table('cp_other_printing_quotations as q')
            ->leftJoin('customers as c', 'c.id', '=', 'q.customer_id')
            ->where('q.job_id', $jobId)
            ->orderByDesc('q.id')
            ->select(['q.*', 'c.name as customer_name'])
            ->first();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function loadJobInvoices(int $jobId): array
    {
        if (! Schema::hasTable('invoices') || ! Schema::hasColumn('invoices', 'job_id')) {
            return [];
        }

        $q = DB::table('invoices')->where('job_id', $jobId);
        if (Schema::hasColumn('invoices', 'is_deleted')) {
            $q->where(function ($w): void {
                $w->whereNull('is_deleted')->orWhere('is_deleted', 0);
            });
        }

        return $q->orderByDesc('id')
            ->select(['id', 'invoice_number', 'final_total', 'amount_paid', 'balance', 'payment_status', 'subtotal', 'gst_amount'])
            ->get()
            ->map(fn ($r) => (array) $r)
            ->all();
    }

    /**
     * @param  list<array<string, mixed>>  $invoices
     * @return list<array<string, mixed>>
     */
    public function loadPaymentHistory(array $invoices): array
    {
        if ($invoices === [] || ! Schema::hasTable('payments')) {
            return [];
        }

        $ids = array_values(array_filter(array_map(static fn ($i) => (int) ($i['id'] ?? 0), $invoices)));
        if ($ids === []) {
            return [];
        }

        return DB::table('payments as p')
            ->join('invoices as i', 'i.id', '=', 'p.invoice_id')
            ->whereIn('p.invoice_id', $ids)
            ->orderByDesc('p.created_at')
            ->limit(30)
            ->select(['p.*', 'i.invoice_number'])
            ->get()
            ->map(fn ($r) => (array) $r)
            ->all();
    }

    /**
     * @return array{count: int, segment: string, last_at: ?string}
     */
    public function customerStats(?int $customerId): array
    {
        $out = ['count' => 0, 'segment' => '—', 'last_at' => null];
        if ($customerId === null || $customerId <= 0 || ! Schema::hasTable('jobs')) {
            return $out;
        }

        $row = DB::table('jobs')
            ->where('customer_id', $customerId)
            ->selectRaw('COUNT(*) AS c, MAX(created_at) AS la')
            ->first();

        if ($row === null) {
            return $out;
        }

        $n = (int) ($row->c ?? 0);
        $out['count'] = $n;
        $out['last_at'] = $row->la !== null ? (string) $row->la : null;
        $out['segment'] = $n <= 1 ? 'New' : ($n >= 6 ? 'Regular' : 'Repeat');

        return $out;
    }

    public function flowchatThreadId(int $jobId): int
    {
        if (! Schema::hasTable('flowchat_threads')) {
            return 0;
        }

        $tid = (int) (DB::table('flowchat_threads')->where('job_id', $jobId)->value('id') ?? 0);
        if ($tid > 0) {
            return $tid;
        }

        $row = ['job_id' => $jobId];
        foreach (['created_at', 'updated_at'] as $col) {
            if (Schema::hasColumn('flowchat_threads', $col)) {
                $row[$col] = now();
            }
        }

        try {
            return (int) DB::table('flowchat_threads')->insertGetId($row);
        } catch (\Throwable) {
            return 0;
        }
    }

    public function addProof(Request $request, int $jobId, int $empId): ?string
    {
        if (! Schema::hasTable('job_timeline')) {
            return 'Timeline is not available.';
        }

        $proofType = in_array($request->input('proof_type'), ['design_draft', 'final_proof'], true)
            ? $request->input('proof_type')
            : 'design_draft';
        $proofNote = trim((string) $request->input('proof_note', ''));
        $proofLabel = $proofType === 'final_proof' ? 'Final Proof' : 'Design Draft';

        /** @var UploadedFile|null $file */
        $file = $request->file('proof_file');
        if ($file === null || ! $file->isValid()) {
            return 'Please choose a proof file.';
        }

        $ext = strtolower($file->getClientOriginalExtension() ?: '');
        $allowed = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'pdf'];
        if (! in_array($ext, $allowed, true)) {
            return 'Unsupported file type. Use JPG, PNG, WEBP, GIF, or PDF.';
        }
        if ($file->getSize() > 10 * 1024 * 1024) {
            return 'File too large (max 10 MB).';
        }

        $dir = public_path('uploads/jobs/proofs');
        if (! is_dir($dir)) {
            mkdir($dir, 0777, true);
        }
        $fname = 'proof_'.$jobId.'_'.time().'_'.bin2hex(random_bytes(4)).'.'.$ext;
        if (! $file->move($dir, $fname)) {
            return 'File upload failed. Please try again.';
        }

        $rel = 'uploads/jobs/proofs/'.$fname;
        $fileType = in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp'], true) ? 'image' : 'document';
        $origName = $file->getClientOriginalName();

        $noteText = $proofLabel.($proofNote !== '' ? ' — '.$proofNote : '');

        $row = [
            'job_id' => $jobId,
            'employee_id' => $empId,
            'update_text' => $noteText,
            'entry_type' => 'proof',
            'file_path' => $rel,
            'file_type' => $fileType,
            'file_name' => $origName,
        ];
        if (Schema::hasColumn('job_timeline', 'via')) {
            $row['via'] = 'dashboard';
        }
        if (Schema::hasColumn('job_timeline', 'created_at')) {
            $row['created_at'] = now();
        }

        $ins = [];
        foreach ($row as $k => $v) {
            if (Schema::hasColumn('job_timeline', $k)) {
                $ins[$k] = $v;
            }
        }

        try {
            DB::table('job_timeline')->insert($ins);
        } catch (\Throwable) {
            return 'Could not save proof.';
        }

        if (Schema::hasColumn('jobs', 'updated_at')) {
            DB::table('jobs')->where('id', $jobId)->update(['updated_at' => now()]);
        }

        return null;
    }

    public function addTimelineUpdate(Request $request, object $job, int $jobId, int $empId): ?string
    {
        if (! Schema::hasTable('job_timeline')) {
            return 'Timeline is not available.';
        }

        $allowedStatuses = self::ALLOWED_STATUSES;
        $newStatus = in_array((string) $request->input('new_status', ''), $allowedStatuses, true)
            ? (string) $request->input('new_status')
            : '';
        $onHoldReason = trim((string) $request->input('on_hold_reason', ''));
        $phaseInput = (string) $request->input('phase_tag', '');
        $newPhase = array_key_exists($phaseInput, self::PHASE_TAGS) ? $phaseInput : '';
        $currentPhase = (string) ($job->phase_tag ?? '');
        $phaseChanged = $newPhase !== $currentPhase;

        $updateText = trim((string) $request->input('update_text', ''));

        $filePath = null;
        $fileType = null;
        $fileName = null;
        $entryType = 'note';

        /** @var UploadedFile|null $tlFile */
        $tlFile = $request->file('tl_file');
        if ($tlFile !== null && $tlFile->isValid()) {
            $ext = strtolower($tlFile->getClientOriginalExtension() ?: '');
            $okExt = ['jpg', 'jpeg', 'png', 'gif', 'pdf', 'doc', 'docx', 'xls', 'xlsx'];
            if (! in_array($ext, $okExt, true) || $tlFile->getSize() > 10 * 1024 * 1024) {
                return 'Invalid file type or size (max 10 MB).';
            }
            $dir = public_path('uploads/timeline');
            if (! is_dir($dir)) {
                mkdir($dir, 0777, true);
            }
            $fname = 'tl_'.$jobId.'_'.time().'.'.$ext;
            if (! $tlFile->move($dir, $fname)) {
                return 'File upload failed.';
            }
            $filePath = 'uploads/timeline/'.$fname;
            $fileType = in_array($ext, ['jpg', 'jpeg', 'png', 'gif'], true) ? 'image' : 'document';
            $fileName = $tlFile->getClientOriginalName();
            $entryType = 'file';
        }

        if ($newStatus === 'Completed' && ! $request->boolean('checkout_confirmed')) {
            return 'Please confirm the print order is complete and packed for delivery before marking Completed.';
        }

        if ($newStatus !== '' && $updateText === '' && $filePath === null) {
            $updateText = 'Status updated to '.$newStatus;
        }
        if ($phaseChanged && $newStatus === '' && $updateText === '' && $filePath === null) {
            $lbl = $newPhase !== '' ? (self::PHASE_TAGS[$newPhase] ?? $newPhase) : '— No Phase —';
            $updateText = 'Production phase set to: '.$lbl;
        }

        if ($updateText === '' && $filePath === null && $newStatus === '' && ! $phaseChanged) {
            return 'Add a note, file, status change, or phase update.';
        }

        $row = [
            'job_id' => $jobId,
            'employee_id' => $empId,
            'update_text' => $updateText,
            'entry_type' => $entryType,
        ];
        if (Schema::hasColumn('job_timeline', 'status_confirmed')) {
            $row['status_confirmed'] = $newStatus;
        }
        if (Schema::hasColumn('job_timeline', 'on_hold_reason')) {
            $row['on_hold_reason'] = $newStatus === 'On Hold' ? $onHoldReason : '';
        }
        if (Schema::hasColumn('job_timeline', 'via')) {
            $row['via'] = 'dashboard';
        }
        if ($filePath !== null) {
            $row['file_path'] = $filePath;
            $row['file_type'] = $fileType;
            $row['file_name'] = $fileName;
        }
        if (Schema::hasColumn('job_timeline', 'created_at')) {
            $row['created_at'] = now();
        }

        $ins = [];
        foreach ($row as $k => $v) {
            if (Schema::hasColumn('job_timeline', $k)) {
                $ins[$k] = $v;
            }
        }

        try {
            DB::table('job_timeline')->insert($ins);
        } catch (\Throwable) {
            return 'Could not save timeline entry.';
        }

        if ($newStatus !== '') {
            $checkoutConf = ($newStatus === 'Completed' && $request->boolean('checkout_confirmed')) ? 1 : 0;
            $now = now();
            $endTime = in_array($newStatus, ['Completed', 'Delivered'], true) ? $now->toDateTimeString() : null;
            $checkoutAt = $checkoutConf ? $now->toDateTimeString() : null;
            $checkoutBy = $checkoutConf ? $empId : null;

            $upd = ['status' => $newStatus];
            if (Schema::hasColumn('jobs', 'end_time') && $endTime !== null) {
                $upd['end_time'] = $endTime;
            }
            if (Schema::hasColumn('jobs', 'updated_at')) {
                $upd['updated_at'] = $now;
            }
            if (Schema::hasColumn('jobs', 'checkout_confirmed')) {
                $upd['checkout_confirmed'] = $checkoutConf;
            }
            if (Schema::hasColumn('jobs', 'checkout_confirmed_at')) {
                $upd['checkout_confirmed_at'] = $checkoutAt;
            }
            if (Schema::hasColumn('jobs', 'checkout_confirmed_by')) {
                $upd['checkout_confirmed_by'] = $checkoutBy;
            }

            $filtered = [];
            foreach ($upd as $k => $v) {
                if (Schema::hasColumn('jobs', $k)) {
                    $filtered[$k] = $v;
                }
            }
            DB::table('jobs')->where('id', $jobId)->update($filtered);
        }

        if ($phaseChanged && Schema::hasColumn('jobs', 'phase_tag')) {
            $pu = ['phase_tag' => $newPhase];
            if (Schema::hasColumn('jobs', 'updated_at')) {
                $pu['updated_at'] = now();
            }
            DB::table('jobs')->where('id', $jobId)->update($pu);
        }

        return null;
    }

    public function recordPayment(Request $request, int $jobId, Employee $user): ?string
    {
        if (! Schema::hasTable('invoices') || ! Schema::hasTable('payments')) {
            return 'Payments are not available.';
        }

        $role = strtolower(trim((string) ($user->role ?? '')));
        $empId = (int) $user->id;

        $invPayId = (int) $request->input('pay_invoice_id', 0);
        $payAmt = round((float) $request->input('pay_amount', 0), 2);
        $payMode = in_array((string) $request->input('pay_mode'), self::PAYMENT_MODES, true)
            ? (string) $request->input('pay_mode')
            : 'cash';
        $payType = in_array((string) $request->input('pay_type'), self::PAYMENT_TYPES, true)
            ? (string) $request->input('pay_type')
            : 'partial';
        $payNotes = trim((string) $request->input('pay_notes', ''));

        $invRow = InvoiceDocumentLoader::loadInvoiceRow($invPayId);
        if ($invRow === null || (int) ($invRow['job_id'] ?? 0) !== $jobId) {
            return 'Select a valid invoice and enter an amount.';
        }

        if ($payAmt <= 0) {
            return 'Select a valid invoice and enter an amount.';
        }

        if ($role === 'employee' && ! InvoiceListController::employeeCanMutate((object) $invRow, $empId)) {
            return 'You do not have permission to record payment for this invoice.';
        }

        try {
            DB::transaction(function () use (
                $invPayId,
                $invRow,
                $payAmt,
                $payMode,
                $payType,
                $payNotes,
                $empId,
                $jobId,
            ): void {
                $customerId = (int) ($invRow['customer_id'] ?? 0);

                $pay = [
                    'invoice_id' => $invPayId,
                    'customer_id' => $customerId,
                    'amount' => $payAmt,
                    'payment_type' => $payType,
                    'payment_mode' => $payMode,
                    'received_by' => $empId,
                ];
                if (Schema::hasColumn('payments', 'notes')) {
                    $pay['notes'] = $payNotes;
                }
                if (Schema::hasColumn('payments', 'created_at')) {
                    $pay['created_at'] = now();
                }

                $filtered = [];
                foreach ($pay as $k => $v) {
                    if (Schema::hasColumn('payments', $k)) {
                        $filtered[$k] = $v;
                    }
                }
                if ($filtered !== []) {
                    DB::table('payments')->insert($filtered);
                }

                $newPaid = round((float) ($invRow['amount_paid'] ?? 0) + $payAmt, 2);
                $finalTotal = (float) ($invRow['final_total'] ?? 0);
                $newBalance = max(0.0, round($finalTotal - $newPaid, 2));
                $newPstatus = $newBalance <= 0 ? 'paid' : ($newPaid > 0 ? 'partial' : 'pending');

                $upd = [
                    'amount_paid' => $newPaid,
                    'balance' => $newBalance,
                    'payment_status' => $newPstatus,
                    'payment_mode' => $payMode,
                ];
                if (Schema::hasColumn('invoices', 'updated_at')) {
                    $upd['updated_at'] = now();
                }
                DB::table('invoices')->where('id', $invPayId)->update($upd);

                sst_touch_job_for_invoice_id($invPayId);
                sst_sync_job_total_for_invoice($invPayId);

                $log = 'Payment ₹'.number_format($payAmt, 2).' recorded ('.$payMode.')';
                $this->insertSystemTimeline($jobId, $empId, $log);
            });
        } catch (\Throwable $e) {
            report($e);

            return 'Could not record payment.';
        }

        return null;
    }

    private function insertSystemTimeline(int $jobId, int $employeeId, string $text): void
    {
        if (! Schema::hasTable('job_timeline')) {
            return;
        }

        $row = [
            'job_id' => $jobId,
            'employee_id' => $employeeId,
            'update_text' => $text,
            'entry_type' => 'system',
        ];
        if (Schema::hasColumn('job_timeline', 'via')) {
            $row['via'] = 'dashboard';
        }
        if (Schema::hasColumn('job_timeline', 'created_at')) {
            $row['created_at'] = now();
        }

        $ins = [];
        foreach ($row as $k => $v) {
            if (Schema::hasColumn('job_timeline', $k)) {
                $ins[$k] = $v;
            }
        }

        try {
            DB::table('job_timeline')->insert($ins);
        } catch (\Throwable) {
            //
        }
    }
}
