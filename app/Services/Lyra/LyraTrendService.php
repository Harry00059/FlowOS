<?php

declare(strict_types=1);

namespace App\Services\Lyra;

use App\Models\LyraScoreSnapshot;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Persists score history and compares simple trends (observe-only).
 */
final class LyraTrendService
{
    /**
     * Persist one scoring snapshot (lightweight row).
     *
     * @param  array<string, mixed>  $scores  from {@see LyraScoringService::calculateScores()}
     */
    public function recordSnapshot(array $scores): void
    {
        if (! (bool) config('lyra.enabled', true)) {
            return;
        }

        try {
            LyraScoreSnapshot::query()->create([
                'reliability_score' => (float) ($scores['reliability_score'] ?? 0),
                'failure_density' => (float) ($scores['failure_density'] ?? 0),
                'workflow_stability' => (float) ($scores['workflow_stability'] ?? 0),
                'activity_score' => (float) ($scores['activity_score'] ?? 0),
                'recorded_at' => now(),
            ]);
            $keep = (int) config('lyra.score_snapshots_retention', 500);
            $keep = max(50, min(5000, $keep));
            $keepIds = LyraScoreSnapshot::query()
                ->orderByDesc('recorded_at')
                ->limit($keep)
                ->pluck('id');
            if ($keepIds->isNotEmpty()) {
                LyraScoreSnapshot::query()->whereNotIn('id', $keepIds)->delete();
            }
        } catch (Throwable $e) {
            Log::warning('lyra.trend_snapshot_failed', ['message' => $e->getMessage()]);
        }
    }

    /**
     * Rolling average failure density from recent snapshots (for dynamic thresholds).
     */
    public function baselineFailureDensity(int $lookbackHours): float
    {
        $lookbackHours = max(1, min(168, $lookbackHours));
        $since = Carbon::now()->subHours($lookbackHours);
        $avg = LyraScoreSnapshot::query()
            ->where('recorded_at', '>=', $since)
            ->avg('failure_density');

        return $avg !== null ? round((float) $avg, 4) : (float) config('lyra.default_baseline_failure_density', 0.05);
    }

    /**
     * @return array{
     *   state: string,
     *   summary: string,
     *   reason: string,
     *   supporting_data: array<string, mixed>
     * }
     */
    public function compareTrend(int $hours): array
    {
        $hours = max(1, min(168, $hours));
        $rows = LyraScoreSnapshot::query()
            ->where('recorded_at', '>=', Carbon::now()->subHours($hours * 2))
            ->orderBy('recorded_at')
            ->get(['reliability_score', 'failure_density', 'workflow_stability', 'activity_score', 'recorded_at']);

        if ($rows->count() < 2) {
            return [
                'state' => 'insufficient_data',
                'summary' => 'Not enough score history to establish a trend yet.',
                'reason' => 'Fewer than two snapshots exist in the lookback window.',
                'supporting_data' => ['snapshot_count' => $rows->count()],
            ];
        }

        $mid = (int) floor($rows->count() / 2);
        $first = $rows->slice(0, $mid);
        $second = $rows->slice($mid);

        $avgRelFirst = (float) $first->avg('reliability_score');
        $avgRelSecond = (float) $second->avg('reliability_score');
        $avgFailFirst = (float) $first->avg('failure_density');
        $avgFailSecond = (float) $second->avg('failure_density');
        $avgActFirst = (float) $first->avg('activity_score');
        $avgActSecond = (float) $second->avg('activity_score');

        $relDelta = $avgRelSecond - $avgRelFirst;
        $failDelta = $avgFailSecond - $avgFailFirst;
        $actDelta = $avgActSecond - $avgActFirst;

        $state = 'stable';
        $summary = 'Operational scores are broadly stable versus earlier snapshots.';
        $reason = 'Second-half averages are within tolerance of the first half for reliability and failure density.';

        if ($relDelta < -5.0 || $failDelta > 0.04) {
            $state = 'degrading';
            $summary = 'Reliability or failure density trend indicates degradation.';
            $reason = 'Later snapshots show lower reliability and/or higher failure density than earlier ones in this window.';
        } elseif ($relDelta > 5.0 && $failDelta < -0.02) {
            $state = 'improving';
            $summary = 'Scores are improving compared with earlier snapshots.';
            $reason = 'Reliability rose and failure density dropped in the more recent snapshot group.';
        }

        if ($actDelta < -8.0 && $state === 'stable') {
            $state = 'instability';
            $summary = 'Activity score dropped materially; workflow rhythm may be uneven.';
            $reason = 'Activity score fell between the first and second half of stored snapshots.';
        }

        return [
            'state' => $state,
            'summary' => $summary,
            'reason' => $reason,
            'supporting_data' => [
                'reliability_delta' => round($relDelta, 2),
                'failure_density_delta' => round($failDelta, 4),
                'activity_delta' => round($actDelta, 2),
                'snapshots_used' => $rows->count(),
            ],
        ];
    }
}
