<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\LyraEvent;
use App\Services\Lyra\LyraWorkforceRecorder;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

final class LyraDetectIdleCommand extends Command
{
    protected $signature = 'lyra:detect-idle';

    protected $description = 'Record idle_detected Lyra events when employee activity falls below the Lyra idle threshold';

    public function handle(LyraWorkforceRecorder $recorder): int
    {
        if (! (bool) config('lyra.enabled', true)) {
            return self::SUCCESS;
        }

        $thresholdMin = max(1, (int) config('lyra.idle_threshold_minutes', 15));
        $cutoff = Carbon::now()->subMinutes($thresholdMin);

        $employeeIds = LyraEvent::query()
            ->where('actor_type', 'employee')
            ->whereNotNull('actor_id')
            ->where('created_at', '>=', Carbon::now()->subDays(7))
            ->distinct()
            ->pluck('actor_id');

        foreach ($employeeIds as $eid) {
            $eid = (int) $eid;
            if ($eid <= 0) {
                continue;
            }
            $last = LyraEvent::query()
                ->where(function ($q) use ($eid): void {
                    $q->where(function ($q2) use ($eid): void {
                        $q2->where('actor_type', 'employee')
                            ->where('actor_id', $eid);
                    })->orWhere(function ($q2) use ($eid): void {
                        $q2->where('event_type', 'idle_detected')
                            ->where('entity_id', $eid);
                    });
                })
                ->orderByDesc('created_at')
                ->first();

            if ($last === null) {
                continue;
            }
            if ($last->created_at->gte($cutoff)) {
                continue;
            }

            $recentIdle = LyraEvent::query()
                ->where('event_type', 'idle_detected')
                ->where('entity_id', $eid)
                ->orderByDesc('created_at')
                ->first();
            if ($recentIdle !== null && $recentIdle->created_at->gte(Carbon::now()->subHour())) {
                continue;
            }

            try {
                $recorder->recordIdleDetected($eid, [
                    'last_event_at' => $last->created_at->toIso8601String(),
                    'threshold_minutes' => $thresholdMin,
                ]);
            } catch (\Throwable) {
                //
            }
        }

        return self::SUCCESS;
    }
}
