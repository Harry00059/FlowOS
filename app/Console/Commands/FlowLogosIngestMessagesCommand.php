<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Jobs\FlowLogos\ProcessFlowLogosMessageJob;
use App\Models\FlowLogosIngestCursor;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class FlowLogosIngestMessagesCommand extends Command
{
    protected $signature = 'flowlogos:ingest-messages {--limit=}';

    protected $description = 'Ingest new flowchat messages into FlowLogos pipeline without touching core chat service';

    public function handle(): int
    {
        if (! (bool) config('flowlogos.enabled', false)) {
            $this->line('FlowLogos disabled; skipping ingest.');

            return self::SUCCESS;
        }

        if (! Schema::hasTable('flowchat_messages') || ! Schema::hasTable('flowlogos_ingest_cursors')) {
            $this->warn('Required tables missing; skipping ingest.');

            return self::SUCCESS;
        }

        $lockSeconds = max(5, (int) config('flowlogos.ingest_lock_seconds', 55));
        $lock = Cache::lock('flowlogos:ingest:lock', $lockSeconds);
        if (! $lock->get()) {
            $this->line('FlowLogos ingest already running; skipping.');

            return self::SUCCESS;
        }

        try {
            $limit = $this->resolveLimit();
            $result = $this->ingestBatch($limit);

            if ($result['dispatched'] > 0) {
                $this->info(sprintf('FlowLogos dispatched %d message(s), last_id=%d', $result['dispatched'], $result['last_id']));
            }

            return self::SUCCESS;
        } finally {
            $lock->release();
        }
    }

    private function resolveLimit(): int
    {
        $default = max(1, (int) config('flowlogos.ingest_limit', 200));
        $raw = $this->option('limit');

        if ($raw === null || $raw === '') {
            return min(1000, $default);
        }

        return max(1, min(1000, (int) $raw));
    }

    /**
     * @return array{dispatched:int,last_id:int}
     */
    private function ingestBatch(int $limit): array
    {
        $cursor = FlowLogosIngestCursor::query()->firstOrCreate(
            ['cursor_key' => 'flowchat_messages'],
            ['last_message_id' => 0, 'updated_at' => now()]
        );

        $query = DB::table('flowchat_messages')
            ->where('id', '>', (int) $cursor->last_message_id)
            ->orderBy('id')
            ->limit($limit);

        if (Schema::hasColumn('flowchat_messages', 'message_type')) {
            $query->where('message_type', 'user');
        }

        $rows = $query->get(['id', 'thread_id', 'sender_id', 'sender_role', 'content']);
        if ($rows->isEmpty()) {
            return ['dispatched' => 0, 'last_id' => (int) $cursor->last_message_id];
        }

        $lastId = (int) $cursor->last_message_id;
        $dispatched = 0;

        foreach ($rows as $row) {
            $messageId = (int) ($row->id ?? 0);
            $threadId = (int) ($row->thread_id ?? 0);
            $senderId = (int) ($row->sender_id ?? 0);
            $senderRole = strtolower(trim((string) ($row->sender_role ?? 'employee')));
            $content = trim((string) ($row->content ?? ''));

            $lastId = max($lastId, $messageId);
            if ($messageId <= 0 || $threadId <= 0 || $content === '') {
                continue;
            }

            $dedupeKey = sprintf('flowlogos:ingest:message:%d', $messageId);
            if (! Cache::add($dedupeKey, 1, now()->addMinutes(30))) {
                continue;
            }

            ProcessFlowLogosMessageJob::dispatch($threadId, $messageId, $senderId, $senderRole, $content);
            $dispatched++;
        }

        $cursor->last_message_id = $lastId;
        $cursor->updated_at = now();
        $cursor->save();

        return ['dispatched' => $dispatched, 'last_id' => $lastId];
    }
}
