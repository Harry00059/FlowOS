<?php

declare(strict_types=1);

namespace App\Services\FlowLogos;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

final class FlowchatAuditLogger
{
    /**
     * @param  array<string,mixed>  $intent
     */
    public function write(int $userId, string $message, array $intent, bool $success, int $latencyMs): void
    {
        try {
            if (Schema::hasTable('flowchat_logs')) {
                DB::table('flowchat_logs')->insert([
                    'user_id' => $userId,
                    'message' => $message,
                    'intent' => json_encode($intent, JSON_UNESCAPED_UNICODE),
                    'success' => $success ? 1 : 0,
                    'latency_ms' => $latencyMs,
                    'created_at' => now(),
                ]);
            }
        } catch (\Throwable) {
            // keep sidecar failures isolated
        }

        Log::build([
            'driver' => 'single',
            'path' => storage_path('logs/flowchat.log'),
            'level' => 'info',
        ])->info('flowchat.command', [
            'user_id' => $userId,
            'message' => $message,
            'intent' => $intent,
            'success' => $success,
            'latency_ms' => $latencyMs,
        ]);
    }
}
