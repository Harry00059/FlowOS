<?php

declare(strict_types=1);

namespace App\Services\Lyra;

use App\Models\LyraEvent;
use Carbon\Carbon;

final class LyraScoringService
{
    /**
     * @return array{
     *   window_hours: int,
     *   since: string,
     *   reliability_score: float,
     *   failure_density: float,
     *   workflow_stability: float,
     *   activity_score: float,
     *   execution_total: int,
     *   execution_failed: int,
     *   execution_blocked: int,
     *   total_events: int,
     *   idle_events: int
     * }
     */
    public function calculateScores(int $hours): array
    {
        $hours = max(1, min(168, $hours));
        $since = Carbon::now()->subHours($hours);

        $executionTotal = (int) LyraEvent::query()
            ->where('created_at', '>=', $since)
            ->where('event_type', LyraEventType::EXECUTION_EVENT)
            ->count();

        $executionFailed = (int) LyraEvent::query()
            ->where('created_at', '>=', $since)
            ->where('event_type', LyraEventType::EXECUTION_EVENT)
            ->where('execution_status', 'failed')
            ->count();

        $executionBlocked = (int) LyraEvent::query()
            ->where('created_at', '>=', $since)
            ->where('event_type', LyraEventType::EXECUTION_EVENT)
            ->where('execution_status', 'blocked')
            ->count();

        $totalEvents = (int) LyraEvent::query()
            ->where('created_at', '>=', $since)
            ->count();

        $idleEvents = (int) LyraEvent::query()
            ->where('created_at', '>=', $since)
            ->where('event_type', LyraEventType::IDLE_DETECTED)
            ->count();

        $failureDensity = $executionTotal > 0
            ? round($executionFailed / $executionTotal, 4)
            : 0.0;

        $blockDensity = $executionTotal > 0
            ? round($executionBlocked / $executionTotal, 4)
            : 0.0;

        $reliability = round(100.0 * (1.0 - min(1.0, $failureDensity)), 2);
        $workflowStability = round(100.0 * (1.0 - min(1.0, $failureDensity * 0.6 + $blockDensity * 0.4)), 2);

        $expectedActivity = max(8.0, $hours * 1.5);
        $activityScore = $totalEvents > 0
            ? round(min(100.0, ($totalEvents / $expectedActivity) * 25.0), 2)
            : 0.0;

        return [
            'window_hours' => $hours,
            'since' => $since->toIso8601String(),
            'reliability_score' => $reliability,
            'failure_density' => $failureDensity,
            'workflow_stability' => $workflowStability,
            'activity_score' => $activityScore,
            'execution_total' => $executionTotal,
            'execution_failed' => $executionFailed,
            'execution_blocked' => $executionBlocked,
            'total_events' => $totalEvents,
            'idle_events' => $idleEvents,
        ];
    }

    /**
     * Same metrics for an earlier window of equal length (for trend comparisons).
     *
     * @return array{failure_density: float, idle_events: int}
     */
    public function snapshotPriorWindow(Carbon $sinceCurrentWindow, int $hours): array
    {
        $hours = max(1, min(168, $hours));
        $end = $sinceCurrentWindow->copy();
        $start = $end->copy()->subHours($hours);

        $executionTotal = (int) LyraEvent::query()
            ->where('created_at', '>=', $start)
            ->where('created_at', '<', $end)
            ->where('event_type', LyraEventType::EXECUTION_EVENT)
            ->count();

        $executionFailed = (int) LyraEvent::query()
            ->where('created_at', '>=', $start)
            ->where('created_at', '<', $end)
            ->where('event_type', LyraEventType::EXECUTION_EVENT)
            ->where('execution_status', 'failed')
            ->count();

        $failureDensity = $executionTotal > 0
            ? round($executionFailed / $executionTotal, 4)
            : 0.0;

        $idleEvents = (int) LyraEvent::query()
            ->where('created_at', '>=', $start)
            ->where('created_at', '<', $end)
            ->where('event_type', LyraEventType::IDLE_DETECTED)
            ->count();

        return [
            'failure_density' => $failureDensity,
            'idle_events' => $idleEvents,
        ];
    }
}
