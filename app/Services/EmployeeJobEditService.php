<?php

namespace App\Services;

use App\Models\Employee;
use App\Support\CredentialEncryption;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Employee job sheet edit actions (legacy edit.php).
 */
final class EmployeeJobEditService
{
    /** @var list<string> */
    private const PRIORITIES = ['urgent', 'high', 'normal', 'low'];

    /**
     * @return object|null Job row with joins or null if not found / no access
     */
    public function loadEditableJob(int $jobId, int $employeeId): ?object
    {
        if (! Schema::hasTable('jobs')) {
            return null;
        }

        try {
            $row = DB::table('jobs as j')
                ->leftJoin('customers as c', 'c.id', '=', 'j.customer_id')
                ->leftJoin('divisions as d', 'd.id', '=', 'j.division_id')
                ->leftJoin('employees as e', 'e.id', '=', 'j.assigned_to')
                ->where('j.id', $jobId)
                ->select([
                    'j.*',
                    'c.name as customer_name',
                    'c.mobile',
                    'c.area',
                    'd.short_code',
                    'd.name as division_name',
                    'e.name as assigned_name',
                ])
                ->first();
        } catch (\Throwable $e) {
            Log::warning('flowos.execution_issue', [
                'context' => 'EmployeeJobEditService::loadEditableJob',
                'job_id' => $jobId,
                'error' => $e->getMessage(),
                'exception' => $e::class,
            ]);

            return null;
        }

        if ($row === null) {
            return null;
        }

        $assigned = isset($row->assigned_to) ? (int) $row->assigned_to : null;
        if ($assigned !== null && $assigned !== $employeeId) {
            return null;
        }

        if ($assigned === null) {
            $createdBy = isset($row->created_by) ? (int) $row->created_by : 0;
            if ($createdBy !== $employeeId) {
                return null;
            }
        }

        return $row;
    }

    /**
     * Job exists and user may add/resolve smart notes: employees only on their own jobs; admin/accountant on any.
     */
    public function jobExistsAndUserCanAccessNotes(int $jobId, Employee $user): ?object
    {
        if (! Schema::hasTable('jobs')) {
            return null;
        }

        $job = DB::table('jobs')->where('id', $jobId)->first();
        if ($job === null) {
            return null;
        }

        $role = strtolower(trim((string) ($user->role ?? '')));
        if (in_array($role, ['admin', 'accountant'], true)) {
            return $job;
        }

        $empId = (int) $user->id;
        $assigned = isset($job->assigned_to) ? (int) $job->assigned_to : null;
        if ($assigned !== null && $assigned !== $empId) {
            return null;
        }
        if ($assigned === null) {
            $createdBy = isset($job->created_by) ? (int) $job->created_by : 0;
            if ($createdBy !== $empId) {
                return null;
            }
        }

        return $job;
    }

    /**
     * @return array{ok: bool, message: string, type: string}
     */
    public function updateStatus(Request $request, object $job, int $jobId, int $employeeId): array
    {
        $allowed = sst_job_allowed_statuses();
        $oldStatus = (string) ($job->status ?? '');
        $newStatus = $this->whitelist((string) $request->input('status', ''), $allowed, $oldStatus);

        if ($newStatus === 'Completed') {
            if (! $request->boolean('checkout_confirmed')) {
                return ['ok' => false, 'message' => 'Please confirm: "I have handed back the Bag and Adapter" before marking as Completed.', 'type' => 'error'];
            }
            if (! $this->checklistCompleteForJob($jobId)) {
                return ['ok' => false, 'message' => 'Complete all QC checklist items before marking Completed.', 'type' => 'error'];
            }
        }

        $now = now();
        $endTime = in_array($newStatus, ['Completed', 'Delivered'], true) ? $now->toDateTimeString() : null;
        $checkoutConf = ($newStatus === 'Completed' && $request->boolean('checkout_confirmed')) ? 1 : 0;
        $checkoutAt = $checkoutConf ? $now->toDateTimeString() : null;
        $checkoutBy = $checkoutConf ? $employeeId : null;

        $update = ['status' => $newStatus];
        if (Schema::hasColumn('jobs', 'end_time')) {
            $update['end_time'] = $endTime;
        }
        if (Schema::hasColumn('jobs', 'updated_at')) {
            $update['updated_at'] = $now;
        }
        if (Schema::hasColumn('jobs', 'checkout_confirmed')) {
            $update['checkout_confirmed'] = $checkoutConf;
        }
        if (Schema::hasColumn('jobs', 'checkout_confirmed_at')) {
            $update['checkout_confirmed_at'] = $checkoutAt;
        }
        if (Schema::hasColumn('jobs', 'checkout_confirmed_by')) {
            $update['checkout_confirmed_by'] = $checkoutBy;
        }

        DB::table('jobs')->where('id', $jobId)->update($update);

        $note = 'Status changed from '.$oldStatus.' → '.$newStatus;
        $this->insertTimeline($jobId, $employeeId, $note, 'status_change');

        $this->logActivity($request, $employeeId, $jobId, 'update_status', 'jobs', "Job #{$job->job_number} status: $oldStatus → $newStatus");

        return ['ok' => true, 'message' => "Status updated to {$newStatus}.", 'type' => 'success'];
    }

    /**
     * @return array{ok: bool, message: string, type: string}
     */
    public function editJobDetails(Request $request, object $job, int $jobId, int $employeeId): array
    {
        $serviceType = trim((string) $request->input('service_type', ''));
        if ($serviceType === '') {
            return ['ok' => false, 'message' => 'Service type is required.', 'type' => 'error'];
        }
        $description = trim((string) $request->input('description', ''));
        $totalAmount = max(0.0, (float) $request->input('total_amount', 0));
        $purchaseCost = max(0.0, (float) $request->input('purchase_cost', 0));
        $advancePaid = max(0.0, (float) $request->input('advance_paid', 0));
        $priority = $this->whitelist((string) $request->input('priority', 'normal'), self::PRIORITIES, 'normal');
        $margin = $totalAmount - $purchaseCost;

        $credUser = trim((string) $request->input('customer_username', ''));
        $credPlain = trim((string) $request->input('customer_password', ''));
        $credEnc = $credPlain !== '' ? CredentialEncryption::encrypt($credPlain) : null;

        $deviceSerial = trim((string) $request->input('device_serial', ''));
        $deviceModel = trim((string) $request->input('device_model', ''));
        $deviceSpecs = trim((string) $request->input('device_specs', ''));
        $etaIn = trim((string) $request->input('eta_datetime', ''));
        $etaSql = $etaIn === '' ? null : $etaIn;

        if ($etaSql !== null && strtotime($etaSql) === false) {
            return ['ok' => false, 'message' => 'Invalid ETA date/time.', 'type' => 'error'];
        }

        $status = (string) ($job->status ?? '');
        $checkoutDone = ! empty($job->checkout_confirmed);

        $update = [
            'service_type' => $serviceType,
            'description' => $description,
            'total_amount' => $totalAmount,
            'purchase_cost' => $purchaseCost,
            'advance_paid' => $advancePaid,
            'margin' => $margin,
            'priority' => $priority,
            'device_serial' => $deviceSerial,
            'device_model' => $deviceModel,
            'device_specs' => $deviceSpecs,
        ];

        if ($etaSql === null) {
            if (Schema::hasColumn('jobs', 'eta_datetime')) {
                $update['eta_datetime'] = null;
            }
        } else {
            $update['eta_datetime'] = $etaSql;
        }

        if (Schema::hasColumn('jobs', 'customer_username')) {
            $update['customer_username'] = $credUser;
        }

        if ($credEnc !== null && $credEnc !== '' && Schema::hasColumn('jobs', 'customer_password_encrypted')) {
            $update['customer_password_encrypted'] = $credEnc;
        }

        if (Schema::hasColumn('jobs', 'updated_at')) {
            $update['updated_at'] = now();
        }

        $filtered = [];
        foreach ($update as $col => $val) {
            if (Schema::hasColumn('jobs', $col)) {
                $filtered[$col] = $val;
            }
        }

        if ($status === 'Completed' || $checkoutDone) {
            foreach (['customer_username', 'customer_password_encrypted'] as $strip) {
                unset($filtered[$strip]);
            }
        }

        DB::table('jobs')->where('id', $jobId)->update($filtered);

        $u = $request->user();
        $name = $u !== null ? (string) ($u->name ?? 'Employee') : 'Employee';
        $note = 'Job details updated by '.$name;
        $this->insertTimeline($jobId, $employeeId, $note, 'note');

        return ['ok' => true, 'message' => 'Job details updated successfully.', 'type' => 'success'];
    }

    /**
     * @return array{ok: bool, message: string, type: string}
     */
    public function addTimelineNote(Request $request, int $jobId, int $employeeId): array
    {
        $note = trim((string) $request->input('note', ''));
        if ($note === '') {
            return ['ok' => false, 'message' => 'Note cannot be empty.', 'type' => 'error'];
        }

        $this->insertTimeline($jobId, $employeeId, $note, 'note');

        return ['ok' => true, 'message' => 'Note added to timeline.', 'type' => 'success'];
    }

    /**
     * @return array{ok: bool, message: string, type: string}
     */
    public function intakeUpload(Request $request, object $job, int $jobId, int $employeeId): array
    {
        if (! empty($job->intake_snap_path ?? null)) {
            return ['ok' => false, 'message' => 'Intake photo already uploaded.', 'type' => 'error'];
        }

        /** @var UploadedFile|null $file */
        $file = $request->file('intake_snap');
        if ($file === null || ! $file->isValid()) {
            return ['ok' => false, 'message' => 'Please select a file.', 'type' => 'error'];
        }

        if (! $this->validateImage($file, 5 * 1024 * 1024)) {
            return ['ok' => false, 'message' => 'Use JPG/PNG, max 5MB.', 'type' => 'error'];
        }

        $ext = strtolower($file->getClientOriginalExtension() ?: 'jpg');
        $fname = 'intake_'.$jobId.'_'.time().'.'.$ext;
        $dir = public_path('uploads/jobs/intake');
        if (! is_dir($dir)) {
            mkdir($dir, 0777, true);
        }
        $file->move($dir, $fname);
        $relPath = 'uploads/jobs/intake/'.$fname;

        if (Schema::hasColumn('jobs', 'intake_snap_path')) {
            $u = ['intake_snap_path' => $relPath];
            if (Schema::hasColumn('jobs', 'intake_snap_at')) {
                $u['intake_snap_at'] = now();
            }
            if (Schema::hasColumn('jobs', 'updated_at')) {
                $u['updated_at'] = now();
            }
            DB::table('jobs')->where('id', $jobId)->update($u);
        }

        $this->insertTimeline($jobId, $employeeId, 'Intake photo uploaded', 'system');

        return ['ok' => true, 'message' => 'Intake photo uploaded.', 'type' => 'success'];
    }

    /**
     * @return array{ok: bool, message: string, type: string}
     */
    public function uploadPhoto(Request $request, int $jobId, int $employeeId): array
    {
        /** @var UploadedFile|null $file */
        $file = $request->file('photo');
        if ($file === null || ! $file->isValid()) {
            return ['ok' => false, 'message' => 'Please select a file to upload.', 'type' => 'error'];
        }

        $max = 5 * 1024 * 1024;
        $allowedExt = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'pdf'];
        $ext = strtolower($file->getClientOriginalExtension() ?: '');
        if (! in_array($ext, $allowedExt, true) || $file->getSize() > $max) {
            return ['ok' => false, 'message' => 'File type not allowed or file too large (max 5MB).', 'type' => 'error'];
        }

        $filename = 'job_'.$jobId.'_'.time().'.'.$ext;
        $dir = public_path('uploads/jobs');
        if (! is_dir($dir)) {
            mkdir($dir, 0777, true);
        }
        $file->move($dir, $filename);
        $webPath = '/uploads/jobs/'.$filename;
        $caption = trim((string) $request->input('caption', ''));

        if (Schema::hasTable('job_files')) {
            $row = [
                'job_id' => $jobId,
                'employee_id' => $employeeId,
                'file_path' => $webPath,
                'file_name' => $filename,
                'caption' => $caption,
            ];
            if (Schema::hasColumn('job_files', 'created_at')) {
                $row['created_at'] = now();
            }
            $ins = [];
            foreach ($row as $k => $v) {
                if (Schema::hasColumn('job_files', $k)) {
                    $ins[$k] = $v;
                }
            }
            if ($ins !== []) {
                DB::table('job_files')->insert($ins);
            }
        }

        $note = 'Photo uploaded'.($caption !== '' ? ': '.$caption : '');
        $this->insertTimelineFile($jobId, $employeeId, $note, $webPath, $filename);

        return ['ok' => true, 'message' => 'Photo uploaded successfully.', 'type' => 'success'];
    }

    /**
     * New note row with `emp_name` joined from employees.
     */
    public function addSmartNote(Request $request, int $jobId, int $employeeId): ?object
    {
        if (! Schema::hasTable('job_notes')) {
            return null;
        }

        $note = trim((string) $request->input('note', ''));
        if ($note === '') {
            return null;
        }

        $type = $this->whitelist((string) $request->input('note_type', 'customer'), [
            'customer', 'parts', 'followup', 'payment', 'access',
        ], 'customer');

        $row = [
            'job_id' => $jobId,
            'employee_id' => $employeeId,
            'note_type' => $type,
            'note' => $note,
            'is_resolved' => 0,
        ];
        if (Schema::hasColumn('job_notes', 'created_at')) {
            $row['created_at'] = now();
        }

        $ins = [];
        foreach ($row as $k => $v) {
            if (Schema::hasColumn('job_notes', $k)) {
                $ins[$k] = $v;
            }
        }

        try {
            $id = DB::table('job_notes')->insertGetId($ins);
        } catch (\Throwable) {
            return null;
        }

        $fresh = DB::table('job_notes as n')
            ->leftJoin('employees as e', 'e.id', '=', 'n.employee_id')
            ->where('n.id', $id)
            ->select(['n.*', 'e.name as emp_name'])
            ->first();

        return $fresh;
    }

    /**
     * @return 'ok'|'not_found'|'already_resolved'
     */
    public function resolveSmartNote(int $jobId, int $noteId, int $employeeId): string
    {
        if (! Schema::hasTable('job_notes')) {
            return 'not_found';
        }

        $n = DB::table('job_notes')->where('id', $noteId)->where('job_id', $jobId)->first();
        if ($n === null) {
            return 'not_found';
        }

        if (Schema::hasColumn('job_notes', 'is_resolved') && (int) ($n->is_resolved ?? 0) === 1) {
            return 'already_resolved';
        }

        $u = ['is_resolved' => 1];
        if (Schema::hasColumn('job_notes', 'resolved_at')) {
            $u['resolved_at'] = now();
        }
        if (Schema::hasColumn('job_notes', 'resolved_by')) {
            $u['resolved_by'] = $employeeId;
        }

        $upd = [];
        foreach ($u as $k => $v) {
            if (Schema::hasColumn('job_notes', $k)) {
                $upd[$k] = $v;
            }
        }

        $affected = DB::table('job_notes')->where('id', $noteId)->where('job_id', $jobId)->update($upd);

        return $affected > 0 ? 'ok' : 'already_resolved';
    }

    /**
     * @return list<object>
     */
    public function loadTimeline(int $jobId): array
    {
        if (! Schema::hasTable('job_timeline')) {
            return [];
        }

        $q = DB::table('job_timeline as t')
            ->leftJoin('employees as e', 'e.id', '=', 't.employee_id')
            ->where('t.job_id', $jobId)
            ->select(['t.*', 'e.name as emp_name'])
            ->orderByDesc('t.created_at');

        return $q->get()->all();
    }

    /**
     * @return list<object>
     */
    public function loadJobFiles(int $jobId): array
    {
        if (! Schema::hasTable('job_files')) {
            return [];
        }

        return DB::table('job_files as f')
            ->leftJoin('employees as e', 'e.id', '=', 'f.employee_id')
            ->where('f.job_id', $jobId)
            ->select(['f.*', 'e.name as emp_name'])
            ->orderByDesc('f.created_at')
            ->get()
            ->all();
    }

    /**
     * @return list<object>
     */
    public function loadSmartNotes(int $jobId): array
    {
        if (! Schema::hasTable('job_notes')) {
            return [];
        }

        $q = DB::table('job_notes as n')
            ->leftJoin('employees as e', 'e.id', '=', 'n.employee_id')
            ->where('n.job_id', $jobId)
            ->select(['n.*', 'e.name as emp_name']);

        if (Schema::hasColumn('job_notes', 'is_resolved')) {
            $q->orderBy('n.is_resolved');
        }
        $q->orderByDesc('n.created_at');

        return $q->get()->all();
    }

    private function checklistCompleteForJob(int $jobId): bool
    {
        if (! Schema::hasTable('job_checklist')) {
            return true;
        }

        $doneCol = null;
        foreach (['is_done', 'done', 'completed'] as $c) {
            if (Schema::hasColumn('job_checklist', $c)) {
                $doneCol = $c;
                break;
            }
        }

        if ($doneCol === null) {
            return true;
        }

        try {
            $total = (int) DB::table('job_checklist')->where('job_id', $jobId)->count();
            if ($total === 0) {
                return true;
            }
            $done = (int) DB::table('job_checklist')
                ->where('job_id', $jobId)
                ->where($doneCol, 1)
                ->count();

            return $done >= $total;
        } catch (\Throwable) {
            return true;
        }
    }

    private function insertTimeline(int $jobId, int $employeeId, string $text, string $entryType): void
    {
        if (! Schema::hasTable('job_timeline')) {
            return;
        }

        $row = [
            'job_id' => $jobId,
            'employee_id' => $employeeId,
            'update_text' => $text,
            'entry_type' => $entryType,
        ];
        if (Schema::hasColumn('job_timeline', 'created_at')) {
            $row['created_at'] = now();
        }

        $ins = [];
        foreach ($row as $k => $v) {
            if (Schema::hasColumn('job_timeline', $k)) {
                $ins[$k] = $v;
            }
        }

        if (count($ins) >= 3) {
            try {
                DB::table('job_timeline')->insert($ins);
            } catch (\Throwable) {
                //
            }
        }
    }

    private function insertTimelineFile(int $jobId, int $employeeId, string $text, string $filePath, string $fileName): void
    {
        if (! Schema::hasTable('job_timeline')) {
            return;
        }

        $row = [
            'job_id' => $jobId,
            'employee_id' => $employeeId,
            'update_text' => $text,
            'entry_type' => 'file',
            'file_path' => $filePath,
            'file_name' => $fileName,
        ];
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

    private function logActivity(Request $request, int $employeeId, int $recordId, string $action, string $module, string $details): void
    {
        if (! Schema::hasTable('activity_log')) {
            return;
        }

        $row = [
            'employee_id' => $employeeId,
            'action' => $action,
            'module' => $module,
            'record_id' => $recordId,
            'details' => $details,
            'ip_address' => $request->ip(),
        ];
        if (Schema::hasColumn('activity_log', 'created_at')) {
            $row['created_at'] = now();
        }

        try {
            DB::table('activity_log')->insert($row);
        } catch (\Throwable) {
            //
        }
    }

    private function validateImage(UploadedFile $file, int $maxBytes): bool
    {
        if ($file->getSize() > $maxBytes) {
            return false;
        }

        $mime = $file->getMimeType();
        $allowed = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];

        return in_array($mime, $allowed, true);
    }

    /**
     * @param  list<string>  $allowed
     */
    private function whitelist(string $value, array $allowed, string $fallback): string
    {
        return in_array($value, $allowed, true) ? $value : $fallback;
    }
}
