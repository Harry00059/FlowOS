<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Employee;
use App\Support\CredentialEncryption;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Non-CP job sheet: data load + actions (legacy jobs/view.php).
 */
final class GeneralJobViewService
{
    /** @var array<string, string> */
    public const PHASE_TAGS = [
        '' => '— No Phase Tag —',
        'Awaiting Deposit' => '💰 Awaiting Deposit',
        'Design in Progress' => '🎨 Design in Progress',
        'Awaiting Customer Approval' => '⏳ Awaiting Customer Approval',
        'Approved - Sent to Press' => '🖨️ Sent to Press',
        'Printing in Progress' => '⚙️ Printing in Progress',
        'Finishing / Binding' => '✂️ Finishing / Binding',
        'Ready for Delivery' => '📦 Ready for Delivery',
        'Out for Delivery' => '🚚 Out for Delivery',
        'Delivered' => '✅ Delivered',
        'Awaiting Parts' => '🔧 Awaiting Parts',
        'Under Repair' => '🛠️ Under Repair',
        'Testing' => '🔍 Testing',
        'Site Visit Scheduled' => '📅 Site Visit Scheduled',
        'Installation in Progress' => '⚡ Installation in Progress',
    ];

    /** @var list<string> */
    private const ON_HOLD_REASONS = ['Customer Approval', 'Stock/Parts', 'Internal Delay', 'Other'];

    public function __construct(
        private readonly CpJobViewService $cp,
        private readonly EmployeeJobEditService $editor,
    ) {}

    public function loadJob(int $jobId): ?object
    {
        return $this->cp->loadJob($jobId);
    }

    /**
     * @return array{count: int, segment: string, last_at: ?string}
     */
    public function customerStats(?int $customerId): array
    {
        return $this->cp->customerStats($customerId);
    }

    public function flowchatThreadId(int $jobId): int
    {
        return $this->cp->flowchatThreadId($jobId);
    }

    public function isGeneralJob(?object $job): bool
    {
        return $job !== null && ! $this->cp->isCpJob($job);
    }

    public function userCanView(?object $job, Employee $user): bool
    {
        if ($job === null || ! $this->isGeneralJob($job)) {
            return false;
        }

        $role = strtolower(trim((string) ($user->role ?? '')));
        if (in_array($role, ['admin', 'accountant'], true)) {
            return true;
        }

        $empId = (int) $user->id;
        $assigned = isset($job->assigned_to) ? (int) $job->assigned_to : null;
        if ($assigned !== null) {
            return $assigned === $empId;
        }

        $createdBy = (int) ($job->created_by ?? 0);

        return $createdBy === $empId;
    }

    /**
     * @return Collection<int, object>
     */
    public function loadTimeline(int $jobId)
    {
        if (! Schema::hasTable('job_timeline')) {
            return collect();
        }

        return DB::table('job_timeline as t')
            ->leftJoin('employees as e', 'e.id', '=', 't.employee_id')
            ->where('t.job_id', $jobId)
            ->select(['t.*', 'e.name as emp_name'])
            ->orderByDesc('t.created_at')
            ->get();
    }

    public function unresolvedNotesCount(int $jobId): int
    {
        if (! Schema::hasTable('job_notes')) {
            return 0;
        }
        $q = DB::table('job_notes')->where('job_id', $jobId);
        if (Schema::hasColumn('job_notes', 'is_resolved')) {
            $q->where(function ($w): void {
                $w->where('is_resolved', 0)->orWhereNull('is_resolved');
            });
        }

        return (int) $q->count();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function loadJobInvoices(int $jobId): array
    {
        return $this->cp->loadJobInvoices($jobId);
    }

    /**
     * @param  array<int, array<string, mixed>>  $invoices
     * @return list<array<string, mixed>>
     */
    public function loadPaymentHistory(array $invoices): array
    {
        return $this->cp->loadPaymentHistory($invoices);
    }

    /**
     * @return array<int, int>
     */
    public function workloadByEmployee(): array
    {
        if (! Schema::hasTable('jobs')) {
            return [];
        }

        $rows = DB::table('jobs')
            ->selectRaw('assigned_to, COUNT(*) as c')
            ->whereNotNull('assigned_to')
            ->whereNotIn('status', ['Completed', 'Delivered', 'Cancelled'])
            ->groupBy('assigned_to')
            ->get();

        $out = [];
        foreach ($rows as $r) {
            $aid = (int) ($r->assigned_to ?? 0);
            if ($aid > 0) {
                $out[$aid] = (int) ($r->c ?? 0);
            }
        }

        return $out;
    }

    /**
     * @return list<array{id: int, name: string}>
     */
    public function employeesForAssign(): array
    {
        if (! Schema::hasTable('employees')) {
            return [];
        }

        $q = DB::table('employees')->orderBy('name');
        if (Schema::hasColumn('employees', 'status')) {
            $q->where('status', 'active');
        }
        if (Schema::hasColumn('employees', 'role')) {
            $q->where('role', 'employee');
        }

        $rows = $q->get(['id', 'name']);
        $out = [];
        foreach ($rows as $r) {
            $out[] = ['id' => (int) $r->id, 'name' => (string) $r->name];
        }

        return $out;
    }

    /**
     * @return list<object>
     */
    public function loadChecklistRows(int $jobId, object $job): array
    {
        if (! Schema::hasTable('job_checklist')) {
            return [];
        }

        $q = DB::table('job_checklist')->where('job_id', $jobId);
        if (Schema::hasColumn('job_checklist', 'sort_order')) {
            $q->orderBy('sort_order')->orderBy('id');
        } else {
            $q->orderBy('id');
        }

        $rows = $q->get()->all();
        if ($rows === [] && sst_job_qc_auto_seed($job)) {
            sst_job_seed_qc_checklist($jobId);
            $q2 = DB::table('job_checklist')->where('job_id', $jobId);
            if (Schema::hasColumn('job_checklist', 'sort_order')) {
                $q2->orderBy('sort_order')->orderBy('id');
            } else {
                $q2->orderBy('id');
            }
            $rows = $q2->get()->all();
        }

        return $rows;
    }

    private function checklistCompleteForJob(int $jobId): bool
    {
        if (! Schema::hasTable('job_checklist')) {
            return true;
        }
        $total = (int) DB::table('job_checklist')->where('job_id', $jobId)->count();
        if ($total === 0) {
            return true;
        }
        if (! Schema::hasColumn('job_checklist', 'is_done')) {
            return true;
        }
        $done = (int) DB::table('job_checklist')->where('job_id', $jobId)->where('is_done', 1)->count();

        return $done >= $total;
    }

    public function quickNote(Request $request, int $jobId, int $empId): ?string
    {
        if (! Schema::hasTable('job_timeline')) {
            return 'Timeline is not available.';
        }
        $text = trim((string) $request->input('quick_note_text', ''));
        if ($text === '') {
            return 'Please enter a note.';
        }

        $row = [
            'job_id' => $jobId,
            'employee_id' => $empId,
            'update_text' => $text,
            'entry_type' => 'note',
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
            return 'Could not save note.';
        }

        return null;
    }

    public function addTimelineUpdate(Request $request, object $job, int $jobId, int $empId): ?string
    {
        if (! Schema::hasTable('job_timeline')) {
            return 'Timeline is not available.';
        }

        $allowedStatuses = sst_job_allowed_statuses();
        $newStatus = in_array((string) $request->input('new_status', ''), $allowedStatuses, true)
            ? (string) $request->input('new_status')
            : '';

        $onHoldReason = trim((string) $request->input('on_hold_reason', ''));
        if ($newStatus === 'On Hold' && ! in_array($onHoldReason, self::ON_HOLD_REASONS, true)) {
            $onHoldReason = '';
        }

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
            $fname = 'tl_'.$jobId.'_'.time().'_'.bin2hex(random_bytes(4)).'.'.$ext;
            if (! $tlFile->move($dir, $fname)) {
                return 'File upload failed.';
            }
            $filePath = 'uploads/timeline/'.$fname;
            $fileType = in_array($ext, ['jpg', 'jpeg', 'png', 'gif'], true) ? 'image' : 'document';
            $fileName = $tlFile->getClientOriginalName();
            $entryType = 'file';
        } else {
            if ($newStatus !== '') {
                $entryType = 'status_change';
            }
        }

        if ($newStatus === 'Completed' && ! $request->boolean('checkout_confirmed')) {
            return 'Please confirm: "I have handed back the Bag and Adapter" before marking as Completed.';
        }

        if ($newStatus === 'Completed' && ! $this->checklistCompleteForJob($jobId)) {
            return 'Complete all QC checklist items before marking Completed.';
        }

        if ($newStatus !== '' && $updateText === '' && $filePath === null) {
            $updateText = 'Status updated to '.$newStatus;
        }
        if ($phaseChanged && $newStatus === '' && $updateText === '' && $filePath === null) {
            $lbl = $newPhase !== '' ? (self::PHASE_TAGS[$newPhase] ?? $newPhase) : '— No Phase —';
            $updateText = 'Production phase set to: '.$lbl;
        }

        $hasChange = ($updateText !== '' || $filePath !== null || $newStatus !== '' || $phaseChanged);
        if (! $hasChange) {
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

    public function assignTechnician(Request $request, object $job, int $jobId, int $empId): ?string
    {
        $newAssign = (int) $request->input('assigned_to', 0);
        $newAssign = $newAssign > 0 ? $newAssign : null;
        $oldAssign = isset($job->assigned_to) ? (int) $job->assigned_to : null;

        if ($newAssign === $oldAssign) {
            return null;
        }

        $nameOld = 'Unassigned';
        $nameNew = 'Unassigned';
        if ($oldAssign !== null && $oldAssign > 0) {
            $nameOld = (string) (DB::table('employees')->where('id', $oldAssign)->value('name') ?? 'Unassigned');
        }
        if ($newAssign !== null && $newAssign > 0) {
            $nameNew = (string) (DB::table('employees')->where('id', $newAssign)->value('name') ?? 'Unassigned');
        }

        $u = ['assigned_to' => $newAssign];
        if (Schema::hasColumn('jobs', 'updated_at')) {
            $u['updated_at'] = now();
        }
        DB::table('jobs')->where('id', $jobId)->update($u);

        $note = 'Assignment: '.$nameOld.' → '.$nameNew;
        $this->insertSystemTimeline($jobId, $empId, $note);

        return null;
    }

    public function saveJobSheetMeta(Request $request, int $jobId): ?string
    {
        $ds = trim((string) $request->input('device_serial', ''));
        $dm = trim((string) $request->input('device_model', ''));
        $dsp = trim((string) $request->input('device_specs', ''));
        $eta = trim((string) $request->input('eta_datetime', ''));
        $etaSql = $eta === '' ? null : $eta;
        if ($etaSql !== null && strtotime($etaSql) === false) {
            return 'Invalid ETA date/time.';
        }

        $upd = [];
        if (Schema::hasColumn('jobs', 'device_serial')) {
            $upd['device_serial'] = $ds;
        }
        if (Schema::hasColumn('jobs', 'device_model')) {
            $upd['device_model'] = $dm;
        }
        if (Schema::hasColumn('jobs', 'device_specs')) {
            $upd['device_specs'] = $dsp;
        }
        if (Schema::hasColumn('jobs', 'eta_datetime')) {
            $upd['eta_datetime'] = $etaSql;
        }
        if (Schema::hasColumn('jobs', 'updated_at')) {
            $upd['updated_at'] = now();
        }
        if ($upd !== []) {
            DB::table('jobs')->where('id', $jobId)->update($upd);
        }

        return null;
    }

    public function checklistToggle(Request $request, int $jobId, int $empId): ?string
    {
        if (! Schema::hasTable('job_checklist')) {
            return 'Checklist not available.';
        }
        $cid = (int) $request->input('checklist_id', 0);
        $to = $request->boolean('checklist_done');
        $exists = DB::table('job_checklist')->where('id', $cid)->where('job_id', $jobId)->exists();
        if (! $exists) {
            return null;
        }

        if ($to) {
            $u = ['is_done' => 1];
            if (Schema::hasColumn('job_checklist', 'done_at')) {
                $u['done_at'] = now();
            }
            if (Schema::hasColumn('job_checklist', 'done_by')) {
                $u['done_by'] = $empId;
            }
            DB::table('job_checklist')->where('id', $cid)->update($u);
        } else {
            $u = ['is_done' => 0];
            if (Schema::hasColumn('job_checklist', 'done_at')) {
                $u['done_at'] = null;
            }
            if (Schema::hasColumn('job_checklist', 'done_by')) {
                $u['done_by'] = null;
            }
            DB::table('job_checklist')->where('id', $cid)->update($u);
        }

        return null;
    }

    public function initQcChecklist(int $jobId, int $empId): ?string
    {
        if (! Schema::hasTable('job_checklist')) {
            return 'Checklist not available.';
        }
        $c = (int) DB::table('job_checklist')->where('job_id', $jobId)->count();
        if ($c === 0) {
            sst_job_seed_qc_checklist($jobId);
            $this->insertSystemTimeline($jobId, $empId, 'QC checklist initialized');
        }

        return null;
    }

    public function intakeSkip(Request $request, int $jobId, int $empId): ?string
    {
        $reason = trim((string) $request->input('skip_reason', ''));
        if ($reason === '') {
            $reason = 'Skipped';
        }
        $this->insertSystemTimeline($jobId, $empId, 'Intake photo skipped: '.$reason);

        return null;
    }

    public function credentialSave(Request $request, int $jobId): ?string
    {
        $username = trim((string) $request->input('customer_username', ''));
        $plain = trim((string) $request->input('customer_password', ''));
        $enc = $plain !== '' ? CredentialEncryption::encrypt($plain) : null;
        if ($enc !== null && $enc === '') {
            $enc = null;
        }

        $upd = [];
        if (Schema::hasColumn('jobs', 'customer_username')) {
            $upd['customer_username'] = $username;
        }
        if ($enc !== null && Schema::hasColumn('jobs', 'customer_password_encrypted')) {
            $upd['customer_password_encrypted'] = $enc;
        }
        if ($upd !== []) {
            DB::table('jobs')->where('id', $jobId)->update($upd);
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

    public function intakeUpload(Request $request, object $job, int $jobId, int $employeeId): ?string
    {
        $res = $this->editor->intakeUpload($request, $job, $jobId, $employeeId);
        if (! ($res['ok'] ?? false)) {
            return (string) ($res['message'] ?? 'Upload failed.');
        }

        return null;
    }

    public function recordPayment(Request $request, int $jobId, Employee $user): ?string
    {
        return $this->cp->recordPayment($request, $jobId, $user);
    }

    /**
     * Concatenate timeline rows for AI final summary (oldest first).
     */
    public function timelineForAiPrompt(int $jobId): string
    {
        if (! Schema::hasTable('job_timeline')) {
            return '';
        }

        $rows = DB::table('job_timeline')
            ->where('job_id', $jobId)
            ->orderBy('created_at')
            ->get(['update_text', 'status_confirmed', 'on_hold_reason', 'entry_type']);

        $lines = [];
        foreach ($rows as $r) {
            $bits = [];
            $t = trim((string) ($r->update_text ?? ''));
            if ($t !== '') {
                $bits[] = $t;
            }
            $st = trim((string) ($r->status_confirmed ?? ''));
            if ($st !== '') {
                $bits[] = 'Status: '.$st;
            }
            $hr = trim((string) ($r->on_hold_reason ?? ''));
            if ($hr !== '') {
                $bits[] = 'On hold: '.$hr;
            }
            if ($bits !== []) {
                $lines[] = implode(' — ', $bits);
            }
        }

        return implode("\n", $lines);
    }
}
