<?php

declare(strict_types=1);

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class DispatchFlowchatLegacyPushJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 5;

    public function __construct(
        private readonly int $threadId,
        private readonly string $text,
        private readonly int $senderId,
    ) {
        $this->onQueue('notifications');
    }

    public function handle(): void
    {
        $cfg = config('flow.flowchat_config_php');
        $lib = config('flow.flowchat_push_lib');
        if (is_string($cfg) && $cfg !== '' && is_file($cfg)) {
            require_once $cfg;
        }

        if (! is_string($lib) || $lib === '' || ! is_file($lib)) {
            return;
        }

        require_once $lib;

        if (! function_exists('fc_push_new_message')) {
            return;
        }

        fc_push_new_message($this->threadId, [
            'content' => $this->text,
            'message_type' => 'user',
            'sender_role' => 'employee',
        ], $this->senderId);
    }
}
