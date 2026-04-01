<?php

declare(strict_types=1);

namespace App\Services\Lyra;

use App\Models\LyraEvent;
use Illuminate\Support\Collection;

final class LyraTraceService
{
    public function __construct(
        private readonly LyraExplainerService $explainer,
    ) {}

    /**
     * @return Collection<int, LyraEvent>
     */
    public function getTrace(string $flowTraceId): Collection
    {
        $flowTraceId = trim($flowTraceId);
        if ($flowTraceId === '') {
            return collect();
        }

        return LyraEvent::query()
            ->where('flow_trace_id', $flowTraceId)
            ->orderBy('created_at')
            ->get();
    }

    /**
     * @param  iterable<int, LyraEvent|array<string, mixed>>  $events
     * @return list<array{time: string, event: string, description: string}>
     */
    public function buildTimeline(iterable $events): array
    {
        $out = [];
        foreach ($events as $row) {
            if ($row instanceof LyraEvent) {
                $out[] = [
                    'time' => $row->created_at->toIso8601String(),
                    'event' => $row->event_type,
                    'description' => $this->explainer->describe($row),
                ];
            } elseif (is_array($row)) {
                $out[] = [
                    'time' => (string) ($row['time'] ?? ''),
                    'event' => (string) ($row['event'] ?? ''),
                    'description' => (string) ($row['description'] ?? ''),
                ];
            }
        }

        return $out;
    }
}
