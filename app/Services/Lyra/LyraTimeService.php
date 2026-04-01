<?php

declare(strict_types=1);

namespace App\Services\Lyra;

use App\Models\LyraEvent;
use Carbon\Carbon;
use Illuminate\Support\Collection;

final class LyraTimeService
{
    /**
     * Approximate span from first to last Lyra event for a flow trace (seconds).
     */
    public function flowTraceDurationSeconds(string $flowTraceId): ?float
    {
        $flowTraceId = trim($flowTraceId);
        if ($flowTraceId === '') {
            return null;
        }
        $first = LyraEvent::query()->where('flow_trace_id', $flowTraceId)->orderBy('created_at')->first();
        $last = LyraEvent::query()->where('flow_trace_id', $flowTraceId)->orderByDesc('created_at')->first();
        if ($first === null || $last === null) {
            return null;
        }

        return (float) $first->created_at->diffInSeconds($last->created_at);
    }

    /**
     * @return array<string, float> job_id => approximate duration in seconds from first to last job event in window
     */
    public function jobDurationsInWindow(Carbon $since): array
    {
        $rows = LyraEvent::query()
            ->where('created_at', '>=', $since)
            ->whereIn('event_type', ['job_started', 'job_status_updated'])
            ->whereNotNull('entity_id')
            ->orderBy('created_at')
            ->get(['entity_id', 'created_at']);

        /** @var array<int, array{min: Carbon, max: Carbon}> $ranges */
        $ranges = [];
        foreach ($rows as $row) {
            $id = (int) $row->entity_id;
            if (! isset($ranges[$id])) {
                $ranges[$id] = ['min' => $row->created_at, 'max' => $row->created_at];
            } else {
                if ($row->created_at->lt($ranges[$id]['min'])) {
                    $ranges[$id]['min'] = $row->created_at;
                }
                if ($row->created_at->gt($ranges[$id]['max'])) {
                    $ranges[$id]['max'] = $row->created_at;
                }
            }
        }
        $out = [];
        foreach ($ranges as $id => $pair) {
            $out[(string) $id] = (float) $pair['min']->diffInSeconds($pair['max']);
        }

        return $out;
    }

    /**
     * @param  Collection<int, LyraEvent>  $events  ordered
     * @return list<array{label: string, seconds: float}>
     */
    public function gapsBetweenEvents(Collection $events): array
    {
        $prev = null;
        $gaps = [];
        foreach ($events as $e) {
            if ($prev instanceof LyraEvent) {
                $gaps[] = [
                    'label' => $prev->event_type.' -> '.$e->event_type,
                    'seconds' => (float) $prev->created_at->diffInSeconds($e->created_at),
                ];
            }
            $prev = $e;
        }

        return $gaps;
    }
}
