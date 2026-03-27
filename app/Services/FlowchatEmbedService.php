<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Employee;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Job-thread FlowChat embed: messages + optional legacy push hook.
 */
final class FlowchatEmbedService
{
    public function __construct(
        private readonly CpJobViewService $cp,
        private readonly GeneralJobViewService $general,
    ) {}

    public function userCanAccessThread(Employee $user, int $threadId): bool
    {
        $job = $this->resolveThreadJob($threadId);

        return $job !== null && $this->userCanViewJob($job, $user);
    }

    public function resolveThreadJob(int $threadId): ?object
    {
        if (! Schema::hasTable('flowchat_threads')) {
            return null;
        }

        $thread = DB::table('flowchat_threads')->where('id', $threadId)->first();
        if ($thread === null) {
            return null;
        }

        $jobId = (int) ($thread->job_id ?? 0);

        return $jobId > 0 ? $this->cp->loadJob($jobId) : null;
    }

    private function userCanViewJob(object $job, Employee $user): bool
    {
        if ($this->cp->isCpJob($job)) {
            return $this->cp->userCanView($job, $user);
        }

        return $this->general->userCanView($job, $user);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getMessages(int $threadId, int $limit): array
    {
        if (! Schema::hasTable('flowchat_messages')) {
            return [];
        }

        $limit = max(1, min(100, $limit));

        $select = ['m.id', 'm.sender_id', 'm.sender_role', 'm.message_type', 'm.content', 'm.created_at', 'e.name as sender_name'];
        if (Schema::hasColumn('flowchat_messages', 'thread_id')) {
            array_unshift($select, 'm.thread_id');
        }

        $q = DB::table('flowchat_messages as m')
            ->leftJoin('employees as e', 'e.id', '=', 'm.sender_id')
            ->where('m.thread_id', $threadId)
            ->orderByDesc('m.id')
            ->limit($limit)
            ->select($select);

        $rows = $q->get()->reverse()->values();

        $out = [];
        foreach ($rows as $row) {
            $one = $this->formatMessageRow($row);
            $one['thread_id'] = $threadId;

            $out[] = $one;
        }

        return $out;
    }

    /**
     * @return array<string, mixed>|null error message or null on success
     */
    public function sendMessage(int $threadId, Employee $user, string $text): ?string
    {
        if (! Schema::hasTable('flowchat_messages')) {
            return 'FlowChat messages are not available.';
        }

        $text = trim($text);
        if ($text === '') {
            return 'Message is empty.';
        }

        if (strlen($text) > 8000) {
            return 'Message is too long.';
        }

        $insert = [];
        if (Schema::hasColumn('flowchat_messages', 'thread_id')) {
            $insert['thread_id'] = $threadId;
        }
        if (Schema::hasColumn('flowchat_messages', 'sender_id')) {
            $insert['sender_id'] = (int) $user->id;
        }
        if (Schema::hasColumn('flowchat_messages', 'sender_role')) {
            $insert['sender_role'] = strtolower(trim((string) ($user->role ?? 'employee')));
        }
        if (Schema::hasColumn('flowchat_messages', 'message_type')) {
            $insert['message_type'] = 'user';
        }
        if (Schema::hasColumn('flowchat_messages', 'content')) {
            $insert['content'] = $text;
        }
        foreach (['file_path', 'file_name', 'file_size'] as $nullCol) {
            if (Schema::hasColumn('flowchat_messages', $nullCol)) {
                $insert[$nullCol] = null;
            }
        }
        if (Schema::hasColumn('flowchat_messages', 'created_at')) {
            $insert['created_at'] = now();
        }
        if (Schema::hasColumn('flowchat_messages', 'updated_at')) {
            $insert['updated_at'] = now();
        }

        if ($insert === []) {
            return 'FlowChat schema is incompatible.';
        }

        try {
            $id = (int) DB::table('flowchat_messages')->insertGetId($insert);
        } catch (\Throwable $e) {
            report($e);

            return 'Could not send message.';
        }

        $this->notifyLegacyPush($threadId, $text, (int) $user->id);

        return null;
    }

    public function markRead(int $threadId, Employee $user, int $messageId): void
    {
        if ($messageId <= 0 || ! Schema::hasTable('flowchat_thread_reads')) {
            return;
        }

        try {
            $existing = DB::table('flowchat_thread_reads')
                ->where('employee_id', (int) $user->id)
                ->where('thread_id', $threadId)
                ->first();
            $prev = (int) ($existing->last_read_message_id ?? 0);
            $newLast = max($prev, $messageId);
            $upsert = [
                'last_read_message_id' => $newLast,
            ];
            if (Schema::hasColumn('flowchat_thread_reads', 'updated_at')) {
                $upsert['updated_at'] = now();
            }
            if ($existing === null && Schema::hasColumn('flowchat_thread_reads', 'created_at')) {
                $upsert['created_at'] = now();
            }
            DB::table('flowchat_thread_reads')->updateOrInsert(
                ['employee_id' => (int) $user->id, 'thread_id' => $threadId],
                $upsert
            );
        } catch (\Throwable) {
            //
        }
    }

    public function unreadCountForEmployee(int $threadId, int $employeeId): int
    {
        if (! Schema::hasTable('flowchat_messages')) {
            return 0;
        }

        if (! Schema::hasTable('flowchat_thread_reads')
            || ! Schema::hasColumn('flowchat_thread_reads', 'last_read_message_id')) {
            return 0;
        }

        $readRow = DB::table('flowchat_thread_reads')
            ->where('thread_id', $threadId)
            ->where('employee_id', $employeeId)
            ->first();
        if ($readRow === null) {
            return 0;
        }

        $last = (int) ($readRow->last_read_message_id ?? 0);

        return (int) DB::table('flowchat_messages')
            ->where('thread_id', $threadId)
            ->where('id', '>', $last)
            ->count();
    }

    /**
     * @return array<string, mixed>
     */
    public function formatMessageRow(object $row): array
    {
        $sid = (int) ($row->sender_id ?? 0);
        $role = (string) ($row->sender_role ?? '');
        $name = (string) ($row->sender_name ?? '');
        if ($name === '' && $sid === 0) {
            $name = 'System';
        }
        if ($name === '' && $role === 'bot') {
            $name = 'Assistant';
        }

        return [
            'id' => (int) ($row->id ?? 0),
            'thread_id' => (int) ($row->thread_id ?? 0),
            'sender_id' => $sid,
            'sender_role' => $role,
            'sender_name' => $name,
            'message_type' => (string) ($row->message_type ?? ''),
            'content' => (string) ($row->content ?? ''),
            'created_at' => $row->created_at !== null
                ? (string) $row->created_at
                : now()->toDateTimeString(),
        ];
    }

    /**
     * Fetch one message by id (for SSE).
     *
     * @return array<string, mixed>|null
     */
    public function getMessageById(int $messageId): ?array
    {
        if (! Schema::hasTable('flowchat_messages') || $messageId <= 0) {
            return null;
        }

        $sel = ['m.id', 'm.sender_id', 'm.sender_role', 'm.message_type', 'm.content', 'm.created_at', 'e.name as sender_name'];
        if (Schema::hasColumn('flowchat_messages', 'thread_id')) {
            array_unshift($sel, 'm.thread_id');
        }

        $row = DB::table('flowchat_messages as m')
            ->leftJoin('employees as e', 'e.id', '=', 'm.sender_id')
            ->where('m.id', $messageId)
            ->select($sel)
            ->first();

        return $row ? $this->formatMessageRow($row) : null;
    }

    private function notifyLegacyPush(int $threadId, string $text, int $senderId): void
    {
        $cfg = config('flow.flowchat_config_php');
        $lib = config('flow.flowchat_push_lib');
        if (is_string($cfg) && $cfg !== '' && is_file($cfg)) {
            try {
                require_once $cfg;
            } catch (\Throwable) {
                //
            }
        }
        if (! is_string($lib) || $lib === '' || ! is_file($lib)) {
            return;
        }
        try {
            require_once $lib;
        } catch (\Throwable) {
            return;
        }
        if (! function_exists('fc_push_new_message')) {
            return;
        }
        try {
            fc_push_new_message($threadId, [
                'content' => $text,
                'message_type' => 'user',
                'sender_role' => 'employee',
            ], $senderId);
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
