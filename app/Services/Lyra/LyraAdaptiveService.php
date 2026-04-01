<?php

declare(strict_types=1);

namespace App\Services\Lyra;

use App\Models\LyraEvent;
use App\Models\LyraPattern;
use App\Models\LyraSignal;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Weighted, decaying signal memory with lightweight self-adaptive growth rates (observe-only).
 */
final class LyraAdaptiveService
{
    private const FAILURE = 'pattern.execution_failure';

    private const IDLE_SPIKE = 'pattern.idle_spike';

    private const STATUS_REVERSAL = 'pattern.job_status_reversal';

    public function digest(Carbon $since): void
    {
        if (! (bool) config('lyra.enabled', true)) {
            return;
        }

        $this->applyDecay();

        $failed = (int) LyraEvent::query()
            ->where('created_at', '>=', $since)
            ->where('event_type', LyraEventType::EXECUTION_EVENT)
            ->where('execution_status', 'failed')
            ->count();
        if ($failed > 0) {
            $this->bumpWeighted(self::FAILURE, 'high', $failed, frequent: $failed >= 3);
            $this->rememberPattern('failure_burst', $failed);
        }

        $idle = (int) LyraEvent::query()
            ->where('created_at', '>=', $since)
            ->where('event_type', LyraEventType::IDLE_DETECTED)
            ->count();
        if ($idle >= (int) config('lyra.adaptive_idle_spike_threshold', 3)) {
            $this->bumpWeighted(self::IDLE_SPIKE, 'medium', max(1, intdiv($idle, 2)), frequent: $idle >= 6);
            $this->rememberPattern('idle_burst', $idle);
        }

        $this->detectStatusReversals($since);
    }

    public function applyDecay(): void
    {
        $windowHours = (int) config('lyra.signal_decay_window_hours', 24);
        $cutoff = Carbon::now()->subHours(max(1, $windowHours));
        $minWeight = (float) config('lyra.signal_min_weight', 0.1);

        try {
            LyraSignal::query()
                ->where(function ($q) use ($cutoff): void {
                    $q->whereNull('last_updated_at')
                        ->orWhere('last_updated_at', '<', $cutoff);
                })
                ->orderBy('id')
                ->chunkById(100, function ($signals) use ($minWeight): void {
                    foreach ($signals as $s) {
                        $decay = (float) ($s->decay_factor > 0 ? $s->decay_factor : (float) config('lyra.default_signal_decay', 0.95));
                        $newWeight = max($minWeight, (float) $s->weight * $decay);
                        if (abs($newWeight - (float) $s->weight) > 0.001) {
                            $s->forceFill([
                                'weight' => round($newWeight, 4),
                                'signal_confidence' => max(0.1, (float) $s->signal_confidence * 0.98),
                            ])->save();
                        }
                    }
                });
        } catch (Throwable $e) {
            Log::warning('lyra.adaptive_decay_failed', ['message' => $e->getMessage()]);
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function topSignals(int $limit = 50): array
    {
        $limit = max(1, min(200, $limit));

        return LyraSignal::query()
            ->orderByDesc('weight')
            ->orderByDesc('count')
            ->orderByDesc('last_seen_at')
            ->limit($limit)
            ->get()
            ->map(static fn (LyraSignal $s): array => [
                'signal_key' => $s->signal_key,
                'count' => (int) $s->count,
                'weight' => round((float) $s->weight, 4),
                'severity' => $s->severity,
                'signal_confidence' => round((float) $s->signal_confidence, 4),
                'last_seen_at' => $s->last_seen_at->toIso8601String(),
            ])
            ->all();
    }

    /** Reduce weight for signals flagged as noisy by the feedback layer. */
    public function dampenSignal(string $signalKey, float $factor = 0.9): void
    {
        $factor = max(0.5, min(1.0, $factor));
        try {
            $s = LyraSignal::query()->where('signal_key', $signalKey)->first();
            if ($s !== null) {
                $s->weight = max((float) config('lyra.signal_min_weight', 0.1), (float) $s->weight * $factor);
                $s->signal_confidence = max(0.1, (float) $s->signal_confidence * 0.95);
                $s->last_updated_at = now();
                $s->save();
            }
        } catch (Throwable $e) {
            Log::warning('lyra.adaptive_dampen_failed', ['message' => $e->getMessage()]);
        }
    }

    private function detectStatusReversals(Carbon $since): void
    {
        $rows = LyraEvent::query()
            ->where('created_at', '>=', $since)
            ->where('event_type', LyraEventType::JOB_STATUS_UPDATED)
            ->orderBy('created_at')
            ->get(['entity_id', 'inputs', 'created_at']);

        /** @var array<int, list<array{old: string, new: string}>> $chain */
        $chain = [];
        foreach ($rows as $row) {
            $jid = (int) ($row->entity_id ?? 0);
            if ($jid <= 0) {
                continue;
            }
            $inputs = is_array($row->inputs) ? $row->inputs : [];
            $o = trim((string) ($inputs['old_status'] ?? ''));
            $n = trim((string) ($inputs['new_status'] ?? ''));
            if ($n === '') {
                continue;
            }
            $chain[$jid][] = ['old' => $o, 'new' => $n];
        }

        foreach ($chain as $transitions) {
            for ($i = 1, $c = count($transitions); $i < $c; $i++) {
                $prev = $transitions[$i - 1];
                $cur = $transitions[$i];
                if ($prev['new'] !== '' && strcasecmp($prev['new'], $cur['old']) === 0
                    && strcasecmp($prev['old'], $cur['new']) === 0
                    && $prev['old'] !== '') {
                    $this->bumpWeighted(self::STATUS_REVERSAL, 'low', 1, frequent: false);

                    break;
                }
            }
        }
    }

    private function bumpWeighted(string $key, string $severity, int $magnitude, bool $frequent): void
    {
        if ($magnitude <= 0) {
            return;
        }

        try {
            $defaultDecay = (float) config('lyra.default_signal_decay', 0.95);
            LyraSignal::query()->firstOrCreate(
                ['signal_key' => $key],
                [
                    'count' => 0,
                    'weight' => 1.0,
                    'severity' => $severity,
                    'decay_factor' => $defaultDecay,
                    'signal_confidence' => 0.5,
                    'last_seen_at' => now(),
                    'last_updated_at' => now(),
                ],
            );

            $growthFast = (float) config('lyra.signal_growth_frequent', 1.35);
            $growthSlow = (float) config('lyra.signal_growth_rare', 0.85);
            $growth = ($frequent ? $growthFast : $growthSlow) * match ($severity) {
                'high' => 1.25,
                'medium' => 1.0,
                default => 0.85,
            };

            $addWeight = $magnitude * $growth;
            LyraSignal::query()->where('signal_key', $key)->increment('count', $magnitude);

            $row = LyraSignal::query()->where('signal_key', $key)->first();
            if ($row === null) {
                return;
            }

            $newWeight = min(1000.0, (float) $row->weight + $addWeight);
            $occ = (int) $row->count;
            $confidence = round(1.0 - exp(-$occ / 25.0), 4);

            $row->forceFill([
                'weight' => round($newWeight, 4),
                'severity' => $severity,
                'signal_confidence' => min(0.99, max((float) $row->signal_confidence, $confidence)),
                'last_seen_at' => now(),
                'last_updated_at' => now(),
            ])->save();
        } catch (Throwable $e) {
            Log::warning('lyra.adaptive_signal_failed', [
                'signal_key' => $key,
                'message' => $e->getMessage(),
            ]);
        }
    }

    private function rememberPattern(string $kind, int $weightHint): void
    {
        try {
            $key = 'pattern_mem:'.$kind.':'.now()->format('Y-m-d-H');
            $p = LyraPattern::query()->firstOrCreate(
                ['pattern_key' => $key],
                ['occurrence_count' => 0, 'last_seen_at' => now(), 'stability_score' => 0],
            );
            $p->increment('occurrence_count', max(1, min(50, $weightHint)));
            $occ = (int) $p->fresh()->occurrence_count;
            $p->forceFill([
                'last_seen_at' => now(),
                'stability_score' => round(min(100.0, 10 * log(1 + $occ, 2)), 2),
            ])->save();
        } catch (Throwable $e) {
            Log::warning('lyra.pattern_memory_failed', ['message' => $e->getMessage()]);
        }
    }
}
