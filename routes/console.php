<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

$hour = max(0, min(23, (int) config('flow.flowchat_daily_briefing_hour', 8)));
Schedule::command('flowchat:daily-briefing')->dailyAt(sprintf('%02d:00', $hour));

$rollupAt = (string) config('flow.expense_summary_monthly_at', '06:30');
Schedule::command('expenses:rollup-monthly')->monthlyOn(1, $rollupAt);

$followupAt = (string) config('flow.followup_reminders_at', '09:15');
Schedule::command('flowchat:followup-reminders')->dailyAt($followupAt);

Schedule::command('flowlogos:ingest-messages --limit=200')->everyMinute()->withoutOverlapping();

Schedule::command('lyra:detect-idle')->everyFifteenMinutes()->withoutOverlapping();
