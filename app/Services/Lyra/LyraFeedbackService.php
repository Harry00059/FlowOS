<?php

declare(strict_types=1);

namespace App\Services\Lyra;

use App\Models\LyraPattern;
use App\Models\LyraSignal;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Lightweight feedback on recurring insights / patterns (observe-only tuning).
 */
final class LyraFeedbackService
{
    /**
     * Record insight fingerprints for this intelligence cycle and nudge adaptive weights.
     *
     * @param  list<string>  $fingerprints  normalized insight_fingerprint hashes
     */
    public function observeCycle(array $fingerprints): void
    {
        if (! (bool) config('lyra.enabled', true) || $fingerprints === []) {
            return;
        }

        foreach ($fingerprints as $fp) {
            $fp = trim($fp);
            if ($fp === '') {
                continue;
            }
            try {
                $pattern = LyraPattern::query()->firstOrCreate(
                    ['pattern_key' => 'insight:'.$fp],
                    ['occurrence_count' => 0, 'last_seen_at' => now(), 'stability_score' => 0],
                );
                $pattern->increment('occurrence_count');
                $occ = (int) $pattern->fresh()->occurrence_count;
                $stability = round(min(100.0, 15.0 * log(1 + $occ, 10)), 2);
                $pattern->forceFill([
                    'last_seen_at' => now(),
                    'stability_score' => $stability,
                ])->save();

                if ($occ >= (int) config('lyra.feedback_recurring_occurrences', 3)) {
                    $this->boostFeedbackSignal('feedback.recurring_insight', (int) min(5, 1 + intdiv($occ, 3)));
                }
            } catch (Throwable $e) {
                Log::warning('lyra.feedback_pattern_failed', ['message' => $e->getMessage()]);
            }
        }

        if ((bool) config('lyra.feedback_dampen_noise', true)) {
            $this->dampenQuietPatterns();
        }
    }

    private function boostFeedbackSignal(string $key, int $delta): void
    {
        try {
            LyraSignal::query()->firstOrCreate(
                ['signal_key' => $key],
                [
                    'count' => 0,
                    'weight' => 1.0,
                    'severity' => 'medium',
                    'decay_factor' => (float) config('lyra.default_signal_decay', 0.95),
                    'signal_confidence' => 0.5,
                    'last_seen_at' => now(),
                    'last_updated_at' => now(),
                ],
            );
            LyraSignal::query()->where('signal_key', $key)->increment('count', $delta);
            $row = LyraSignal::query()->where('signal_key', $key)->first();
            if ($row !== null) {
                $row->weight = min(1000.0, (float) $row->weight + (0.25 * $delta));
                $row->signal_confidence = min(0.99, (float) $row->signal_confidence + 0.02);
                $row->last_seen_at = now();
                $row->last_updated_at = now();
                $row->save();
            }
        } catch (Throwable $e) {
            Log::warning('lyra.feedback_signal_boost_failed', ['message' => $e->getMessage()]);
        }
    }

    private function dampenQuietPatterns(): void
    {
        try {
            $cutoffDays = (int) config('lyra.feedback_noise_age_days', 14);
            LyraPattern::query()
                ->where('occurrence_count', '=', 1)
                ->where('last_seen_at', '<', now()->subDays($cutoffDays))
                ->delete();
        } catch (Throwable) {
            //
        }
    }
}
