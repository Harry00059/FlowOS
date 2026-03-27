<?php

namespace App\Console\Commands;

use App\Services\FlowchatDailyBriefingService;
use App\Services\FlowchatPushSender;
use Illuminate\Console\Command;

/**
 * Daily briefing push for field staff (FlowChat Phase 9).
 * Legacy: sst_test/cron/daily_briefing.php — schedule: 0 8 * * * php artisan flowchat:daily-briefing
 */
class FlowchatDailyBriefingCommand extends Command
{
    protected $signature = 'flowchat:daily-briefing
                            {--dry-run : Build messages without calling fc_send_push}';

    protected $description = 'Send FlowChat morning push with today’s open jobs per field employee';

    public function handle(FlowchatPushSender $pushSender): int
    {
        $dry = (bool) $this->option('dry-run');

        if (! $dry && ! $pushSender->isConfigured()) {
            $this->error('FLOWCHAT_PUSH_LIB is not set or file missing; use --dry-run to preview.');

            return self::FAILURE;
        }

        $service = new FlowchatDailyBriefingService($pushSender);
        $stats = $service->run($dry);

        $logLine = sprintf(
            "[%s] flowchat daily briefing: sent=%d skipped_no_jobs=%d push_failed=%s dry_run=%s\n",
            now()->toIso8601String(),
            $stats['sent'],
            $stats['skipped_no_jobs'],
            (string) $stats['push_failed'],
            $dry ? 'yes' : 'no'
        );
        file_put_contents(storage_path('logs/daily_briefing.log'), $logLine, FILE_APPEND);

        $this->info($logLine);

        if ($stats['push_failed'] > 0) {
            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
