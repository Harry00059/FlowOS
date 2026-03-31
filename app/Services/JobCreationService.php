<?php

namespace App\Services;

use App\Contracts\CreatesJobs;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Creates jobs with legacy-compatible job numbers and side effects (timeline, activity, FlowChat).
 */
final class JobCreationService implements CreatesJobs
{
    /**
     * @return array{id: int, short_code: string, service_type: string, show_post_create_modal: bool}
     */
    public function create(Request $request, int $employeeId, array $validated): array
    {
        if (! Schema::hasTable('jobs')) {
            throw new \RuntimeException('Jobs table is not available.');
        }

        $divisionId = (int) $validated['division_id'];
        $customerId = (int) $validated['customer_id'];
        $assignedTo = isset($validated['assigned_to']) && (int) $validated['assigned_to'] > 0
            ? (int) $validated['assigned_to']
            : null;
        $serviceType = (string) $validated['service_type'];
        $description = trim((string) ($validated['description'] ?? ''));
        $priority = (string) $validated['priority'];
        $paymentMode = (string) $validated['payment_mode'];
        $purchaseCost = (float) ($validated['purchase_cost'] ?? 0);
        $totalAmount = (float) ($validated['total_amount'] ?? 0);
        $advancePaid = (float) ($validated['advance_paid'] ?? 0);
        $margin = $totalAmount - $purchaseCost;

        $divRow = DB::table('divisions')->where('id', $divisionId)->first();
        if ($divRow === null) {
            throw new \InvalidArgumentException('Invalid division.');
        }

        $shortCode = strtoupper(trim((string) ($divRow->short_code ?? 'GC')));
        $jobNumber = $this->nextJobNumber($divisionId, $shortCode);

        $now = now();

        return DB::transaction(function () use (
            $request,
            $employeeId,
            $divisionId,
            $customerId,
            $assignedTo,
            $serviceType,
            $description,
            $priority,
            $paymentMode,
            $purchaseCost,
            $totalAmount,
            $advancePaid,
            $margin,
            $jobNumber,
            $shortCode,
            $now
        ): array {
            $insert = [
                'job_number' => $jobNumber,
                'division_id' => $divisionId,
                'customer_id' => $customerId,
                'assigned_to' => $assignedTo,
                'service_type' => $serviceType,
                'description' => $description,
                'status' => 'Pending',
                'priority' => $priority,
                'payment_mode' => $paymentMode,
                'purchase_cost' => $purchaseCost,
                'total_amount' => $totalAmount,
                'advance_paid' => $advancePaid,
                'margin' => $margin,
                'created_by' => $employeeId,
            ];

            if (Schema::hasColumn('jobs', 'created_at')) {
                $insert['created_at'] = $now;
            }
            if (Schema::hasColumn('jobs', 'updated_at')) {
                $insert['updated_at'] = $now;
            }

            $filtered = [];
            foreach ($insert as $col => $val) {
                if (Schema::hasColumn('jobs', $col)) {
                    $filtered[$col] = $val;
                }
            }

            $newId = DB::table('jobs')->insertGetId($filtered);

            if ($description !== '' && Schema::hasTable('job_timeline')) {
                $this->insertTimelineEntry($newId, $employeeId, $description);
            }

            $this->logActivity($request, $employeeId, $newId, 'create_job', 'jobs', "Created job: {$jobNumber}");

            $this->maybeFlowchatHooks($newId, $assignedTo);

            $showModal = ($shortCode === 'GC' && in_array($serviceType, ['CCTV Installation', 'CCTV Service'], true))
                || ($shortCode === 'CP');

            return [
                'id' => (int) $newId,
                'short_code' => $shortCode,
                'service_type' => $serviceType,
                'show_post_create_modal' => $showModal,
            ];
        });
    }

    private function nextJobNumber(int $divisionId, string $shortCode): string
    {
        $max = 0;
        try {
            $row = DB::table('jobs')
                ->where('division_id', $divisionId)
                ->where('job_number', 'like', '%-%')
                ->selectRaw('MAX(CAST(SUBSTRING_INDEX(job_number, \'-\', -1) AS UNSIGNED)) AS max_num')
                ->first();
            $max = (int) ($row->max_num ?? 0);
        } catch (\Throwable) {
            $max = 0;
        }

        $next = $max + 1;

        return $shortCode.'-'.str_pad((string) $next, 3, '0', STR_PAD_LEFT);
    }

    private function insertTimelineEntry(int $jobId, int $employeeId, string $description): void
    {
        $row = [
            'job_id' => $jobId,
            'employee_id' => $employeeId,
            'update_text' => $description,
        ];
        if (Schema::hasColumn('job_timeline', 'ai_extracted_status')) {
            $row['ai_extracted_status'] = 'Pending';
        }
        if (Schema::hasColumn('job_timeline', 'status_confirmed')) {
            $row['status_confirmed'] = 'Pending';
        }
        if (Schema::hasColumn('job_timeline', 'via')) {
            $row['via'] = 'dashboard';
        }
        if (Schema::hasColumn('job_timeline', 'created_at')) {
            $row['created_at'] = now();
        }

        $filtered = [];
        foreach ($row as $k => $v) {
            if (Schema::hasColumn('job_timeline', $k)) {
                $filtered[$k] = $v;
            }
        }

        if (count($filtered) >= 3) {
            try {
                DB::table('job_timeline')->insert($filtered);
            } catch (\Throwable) {
                //
            }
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

    private function maybeFlowchatHooks(int $jobId, ?int $assignedTo): void
    {
        $cfg = config('flow.flowchat_config_php');
        if (is_string($cfg) && $cfg !== '' && is_file($cfg)) {
            try {
                require_once $cfg;
            } catch (\Throwable) {
                //
            }
        }

        $lib = config('flow.flowchat_push_lib');
        if (is_string($lib) && $lib !== '' && is_file($lib)) {
            try {
                require_once $lib;
            } catch (\Throwable) {
                //
            }
        }

        if (function_exists('fc_get_or_create_job_thread')) {
            try {
                fc_get_or_create_job_thread($jobId);
            } catch (\Throwable) {
                //
            }
        }

        if ($assignedTo !== null && $assignedTo > 0 && function_exists('fc_push_new_job')) {
            try {
                fc_push_new_job($jobId, $assignedTo);
            } catch (\Throwable) {
                //
            }
        }
    }
}
