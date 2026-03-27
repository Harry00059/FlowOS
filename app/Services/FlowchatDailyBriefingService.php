<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;

/**
 * FlowChat Phase 9: morning push listing open jobs per field employee (legacy cron/daily_briefing.php).
 */
final class FlowchatDailyBriefingService
{
    public function __construct(
        private readonly FlowchatPushSender $pushSender,
    ) {}

    /**
     * @return array{sent: int, skipped_no_jobs: int, push_failed: int}
     */
    public function run(bool $dryRun = false): array
    {
        $sent = 0;
        $skippedNoJobs = 0;
        $pushFailed = 0;

        if (! Schema::hasTable('employees') || ! Schema::hasTable('jobs')) {
            return ['sent' => 0, 'skipped_no_jobs' => 0, 'push_failed' => 0];
        }

        $hasStart = Schema::hasColumn('jobs', 'start_time');
        $hasUpdated = Schema::hasColumn('jobs', 'updated_at');
        $dateExpr = $hasStart
            ? 'DATE(COALESCE(j.start_time, j.created_at))'
            : 'DATE(j.created_at)';

        $employees = DB::table('employees as e')
            ->select(['e.id', 'e.name'])
            ->whereRaw('LOWER(TRIM(e.role)) IN (?, ?)', ['employee', 'hr'])
            ->get();

        $today = now()->toDateString();
        $flowchatUrl = rtrim(URL::to('/flowchat/'), '/').'/';

        foreach ($employees as $emp) {
            $eid = (int) $emp->id;

            $q = DB::table('jobs as j')
                ->leftJoin('customers as c', 'c.id', '=', 'j.customer_id')
                ->select(['j.job_number', 'j.status', 'c.name as customer_name'])
                ->where('j.assigned_to', $eid)
                ->whereNotIn('j.status', ['Completed', 'Delivered', 'Cancelled'])
                ->whereRaw("$dateExpr <= ?", [$today]);

            if ($hasUpdated) {
                $q->orderByDesc('j.updated_at');
            } else {
                $q->orderByDesc('j.id');
            }

            $jobs = $q->limit(8)->get()->map(fn ($r) => (array) $r)->all();

            if ($jobs === []) {
                $skippedNoJobs++;

                continue;
            }

            $lines = [];
            foreach ($jobs as $j) {
                $lines[] = ($j['job_number'] ?? '').' · '.($j['customer_name'] ?? '').' ('.($j['status'] ?? '').')';
            }

            $body = implode("\n", array_slice($lines, 0, 5));
            if (count($lines) > 5) {
                $body .= "\n+".(count($lines) - 5).' more';
            }

            $payload = [
                'title' => '📋 Today’s jobs',
                'body' => $body,
                'url' => $flowchatUrl,
            ];

            if ($dryRun) {
                $sent++;

                continue;
            }

            if ($this->pushSender->send($eid, $payload)) {
                $sent++;
            } else {
                $pushFailed++;
            }
        }

        return [
            'sent' => $sent,
            'skipped_no_jobs' => $skippedNoJobs,
            'push_failed' => $pushFailed,
        ];
    }
}
