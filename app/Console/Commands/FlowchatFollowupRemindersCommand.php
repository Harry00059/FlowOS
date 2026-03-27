<?php

namespace App\Console\Commands;

use App\Services\FlowchatFollowupRemindersService;
use Illuminate\Console\Command;

/**
 * Warranty / AMC follow-up due reminders + on-hold job nudges (FlowChat Phase 9).
 * Legacy: sst_test/cron/followup_reminders.php — schedule: 15 9 * * * php artisan flowchat:followup-reminders
 */
class FlowchatFollowupRemindersCommand extends Command
{
    protected $signature = 'flowchat:followup-reminders
                            {--dry-run : Do not send pushes or write messages / DB updates}';

    protected $description = 'Notify due job follow-ups (push) and post on-hold system messages in FlowChat';

    public function handle(FlowchatFollowupRemindersService $service): int
    {
        $dry = (bool) $this->option('dry-run');

        $result = $service->run($dry);

        $logLine = sprintf(
            "[%s] followups notified: %d, on-hold system msgs: %d, followup_push_failed: %d ok=%s err=%s\n",
            now()->toIso8601String(),
            $result['followups_notified'],
            $result['on_hold_messages'],
            $result['followup_push_failed'],
            ($result['ok'] ?? false) ? 'yes' : 'no',
            $result['error'] ?? ''
        );
        file_put_contents(storage_path('logs/followup_reminders.log'), $logLine, FILE_APPEND);

        if (! ($result['ok'] ?? false)) {
            $this->error($result['error'] ?? 'Failed');

            return self::FAILURE;
        }

        $this->info(trim($logLine));

        if ($result['followup_push_failed'] > 0) {
            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
