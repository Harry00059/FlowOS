<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;

/**
 * FlowChat Phase 9: warranty/AMC follow-up due pushes + on-hold thread nudges (legacy followup_reminders.php).
 */
final class FlowchatFollowupRemindersService
{
    public function __construct(
        private readonly FlowchatPushSender $pushSender,
    ) {}

    /**
     * On-hold nudges run first so a missing push library does not block them.
     *
     * @return array{
     *   ok: bool,
     *   error: ?string,
     *   followups_notified: int,
     *   on_hold_messages: int,
     *   followup_push_failed: int
     * }
     */
    public function run(bool $dryRun): array
    {
        $followupPushFailed = 0;
        $onHoldMessages = $this->processOnHoldJobs($dryRun);

        if (! $dryRun && ! $this->pushSender->isConfigured() && $this->hasPendingFollowupRows()) {
            return [
                'ok' => false,
                'error' => 'FLOWCHAT_PUSH_LIB is not set or file missing; required for due follow-up notifications.',
                'followups_notified' => 0,
                'on_hold_messages' => $onHoldMessages,
                'followup_push_failed' => 0,
            ];
        }

        $followupsNotified = $this->processDueFollowups($dryRun, $followupPushFailed);

        return [
            'ok' => true,
            'error' => null,
            'followups_notified' => $followupsNotified,
            'on_hold_messages' => $onHoldMessages,
            'followup_push_failed' => $followupPushFailed,
        ];
    }

    private function hasPendingFollowupRows(): bool
    {
        if (! Schema::hasTable('job_followups') || ! Schema::hasColumn('job_followups', 'notified_at')) {
            return false;
        }

        $today = now()->toDateString();
        $end = now()->addDays(7)->toDateString();

        return DB::table('job_followups as f')
            ->where('f.status', 'pending')
            ->whereNull('f.notified_at')
            ->whereBetween('f.due_date', [$today, $end])
            ->exists();
    }

    private function processDueFollowups(bool $dryRun, int &$followupPushFailed): int
    {
        if (! Schema::hasTable('job_followups') || ! Schema::hasTable('jobs')) {
            return 0;
        }

        if (! Schema::hasColumn('job_followups', 'notified_at')) {
            return 0;
        }

        $today = now()->toDateString();
        $end = now()->addDays(7)->toDateString();

        $rows = DB::table('job_followups as f')
            ->join('jobs as j', 'j.id', '=', 'f.job_id')
            ->leftJoin('customers as c', 'c.id', '=', 'f.customer_id')
            ->where('f.status', 'pending')
            ->whereNull('f.notified_at')
            ->whereBetween('f.due_date', [$today, $end])
            ->orderBy('f.due_date')
            ->limit(200)
            ->select([
                'f.id',
                'f.job_id',
                'f.employee_id',
                'f.due_date',
                'f.followup_type',
                'f.notes',
                'j.job_number',
                'c.name as customer_name',
            ])
            ->get();

        $count = 0;
        foreach ($rows as $row) {
            $eid = (int) ($row->employee_id ?? 0);
            if ($eid <= 0) {
                $eid = (int) (DB::table('jobs')->where('id', (int) $row->job_id)->value('assigned_to') ?? 0);
            }
            if ($eid <= 0) {
                continue;
            }

            $title = '🔔 Follow-up: '.($row->job_number ?? '');
            $body = ($row->followup_type ?? '').' due '.($row->due_date ?? '').' · '.($row->customer_name ?? '');
            $body = mb_substr($body, 0, 120, 'UTF-8');

            $jobUrl = rtrim(URL::to('/flowchat/'), '/').'/#job-'.(int) $row->job_id;

            $payload = [
                'title' => $title,
                'body' => $body,
                'url' => $jobUrl,
            ];

            if ($dryRun) {
                $count++;

                continue;
            }

            $sent = $this->pushSender->send($eid, $payload);
            if (! $sent) {
                $followupPushFailed++;

                continue;
            }

            DB::table('job_followups')
                ->where('id', (int) $row->id)
                ->update(['notified_at' => now()]);

            $count++;
        }

        return $count;
    }

    private function processOnHoldJobs(bool $dryRun): int
    {
        if (! Schema::hasTable('jobs') || ! Schema::hasTable('flowchat_threads') || ! Schema::hasTable('flowchat_messages')) {
            return 0;
        }

        $todayStr = now()->toDateString();

        $jobs = DB::table('jobs as j')
            ->leftJoin('customers as c', 'c.id', '=', 'j.customer_id')
            ->where('j.status', 'On Hold')
            ->whereNotNull('j.assigned_to')
            ->where('j.assigned_to', '>', 0)
            ->limit(100)
            ->select(['j.id', 'j.job_number', 'j.assigned_to', 'c.name as customer_name'])
            ->get();

        $count = 0;
        foreach ($jobs as $job) {
            $jid = (int) $job->id;

            $dupQ = DB::table('flowchat_messages as m')
                ->join('flowchat_threads as t', 't.id', '=', 'm.thread_id')
                ->where('t.job_id', $jid)
                ->where('m.message_type', 'system')
                ->where('m.content', 'like', '%On hold reminder%');
            if (Schema::hasColumn('flowchat_messages', 'created_at')) {
                $dupQ->whereDate('m.created_at', $todayStr);
            }
            $dup = $dupQ->exists();

            if ($dup) {
                continue;
            }

            $tid = $this->getOrCreateThreadForJob($jid);
            if ($tid <= 0) {
                continue;
            }

            $msg = '📌 On hold reminder: '.($job->job_number ?? '').' — '.($job->customer_name ?? '').' still on hold. Update status or add a note.';

            if ($dryRun) {
                $count++;

                continue;
            }

            $this->insertSystemMessage($tid, $msg);
            $this->notifyNewMessageLegacy($tid, $msg);
            $count++;
        }

        return $count;
    }

    private function getOrCreateThreadForJob(int $jobId): int
    {
        $tid = (int) DB::table('flowchat_threads')->where('job_id', $jobId)->value('id');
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
        } catch (\Throwable $e) {
            report($e);

            return 0;
        }
    }

    private function insertSystemMessage(int $threadId, string $content): void
    {
        $insert = [
            'thread_id' => $threadId,
            'sender_id' => 0,
            'sender_role' => 'bot',
            'message_type' => 'system',
            'content' => $content,
            'file_path' => null,
            'file_name' => null,
            'file_size' => null,
        ];
        if (Schema::hasColumn('flowchat_messages', 'created_at')) {
            $insert['created_at'] = now();
        }
        if (Schema::hasColumn('flowchat_messages', 'updated_at')) {
            $insert['updated_at'] = now();
        }

        DB::table('flowchat_messages')->insert($insert);
    }

    /**
     * Best-effort: legacy push_lib may broadcast the new message to subscribers.
     */
    private function notifyNewMessageLegacy(int $threadId, string $content): void
    {
        $this->loadLegacyFlowchatLibs();
        if (! function_exists('fc_push_new_message')) {
            return;
        }

        try {
            fc_push_new_message($threadId, [
                'content' => $content,
                'message_type' => 'system',
                'sender_role' => 'bot',
            ], 0);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    private function loadLegacyFlowchatLibs(): void
    {
        static $loaded = false;
        if ($loaded) {
            return;
        }
        $loaded = true;

        $cfg = config('flow.flowchat_config_php');
        if (is_string($cfg) && $cfg !== '' && is_file($cfg)) {
            require_once $cfg;
        }

        $lib = config('flow.flowchat_push_lib');
        if (is_string($lib) && $lib !== '' && is_file($lib)) {
            require_once $lib;
        }
    }
}
