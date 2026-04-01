<?php

declare(strict_types=1);

namespace App\Services\Lyra;

use App\Models\LyraEvent;
use App\Models\LyraPattern;
use Carbon\Carbon;
use Illuminate\Http\Request;

final class LyraOverviewService
{
    private const WORKFORCE_TYPES = [
        LyraEventType::LOGIN,
        LyraEventType::LOGOUT,
        'employee_login',
        'employee_logout',
        LyraEventType::JOB_STARTED,
        LyraEventType::JOB_STATUS_UPDATED,
        LyraEventType::IDLE_DETECTED,
    ];

    public function __construct(
        private readonly LyraTraceService $traceService,
        private readonly LyraInsightService $insights,
        private readonly LyraPredictionService $predictions,
        private readonly LyraExplainerService $explainer,
        private readonly LyraTimeService $time,
        private readonly LyraScoringService $scoring,
        private readonly LyraAdaptiveService $adaptive,
        private readonly LyraFingerprintService $fingerprint,
        private readonly LyraTrendService $trend,
        private readonly LyraFeedbackService $feedback,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function build(Request $request): array
    {
        $hours = (int) $request->query('hours', (int) config('lyra.overview_window_hours', 24));
        $hours = max(1, min(168, $hours));
        $since = Carbon::now()->subHours($hours);

        $flowTraceId = trim((string) $request->query('flow_trace_id', ''));

        $this->adaptive->digest($since);

        $scores = $this->scoring->calculateScores($hours);
        $this->trend->recordSnapshot($scores);

        $timeline = [];
        if ($flowTraceId !== '') {
            $timeline = $this->traceService->buildTimeline($this->traceService->getTrace($flowTraceId));
        }

        $insightPack = $this->insights->generate($since, $hours);
        $insightList = $insightPack['messages'];
        $insightsDetail = $insightPack['detail'];
        $anomalies = $insightPack['anomalies'];

        $predPack = $this->predictions->generate($since, $hours);
        $predictionList = $predPack['messages'];
        $predictionsDetail = $predPack['detail'];

        $this->feedback->observeCycle($insightPack['fingerprints']);

        $signals = $this->adaptive->topSignals(50);
        $trendSummary = $this->trend->compareTrend($hours);

        $fpUser = $this->fingerprint->failuresByUser($since);
        $fpJob = $this->fingerprint->failuresByJob($since);
        $fpIntent = $this->fingerprint->failuresByIntent($since);

        $workforceRows = LyraEvent::query()
            ->where('created_at', '>=', $since)
            ->whereIn('event_type', self::WORKFORCE_TYPES)
            ->orderByDesc('created_at')
            ->limit(200)
            ->get();

        $workforce = [];
        foreach ($workforceRows as $row) {
            $workforce[] = [
                'time' => $row->created_at->toIso8601String(),
                'event' => $row->event_type,
                'description' => $this->explainer->describe($row),
                'entity_id' => $row->entity_id,
                'actor_id' => $row->actor_id,
            ];
        }

        $metrics = [
            'window_hours' => $hours,
            'since' => $since->toIso8601String(),
            'execution_events' => LyraEvent::query()
                ->where('created_at', '>=', $since)
                ->where('event_type', LyraEventType::EXECUTION_EVENT)
                ->count(),
            'execution_blocked' => LyraEvent::query()
                ->where('created_at', '>=', $since)
                ->where('event_type', LyraEventType::EXECUTION_EVENT)
                ->where('execution_status', 'blocked')
                ->count(),
            'execution_failed' => LyraEvent::query()
                ->where('created_at', '>=', $since)
                ->where('event_type', LyraEventType::EXECUTION_EVENT)
                ->where('execution_status', 'failed')
                ->count(),
            'workforce_events' => $workforceRows->count(),
            'flow_trace_duration_seconds' => $flowTraceId !== ''
                ? $this->time->flowTraceDurationSeconds($flowTraceId)
                : null,
        ];

        $alerts = [];
        foreach ($insightList as $line) {
            if (str_contains(strtolower($line), 'failed') || str_contains(strtolower($line), 'blocked')) {
                $alerts[] = $line;
            }
        }
        foreach ($predictionList as $line) {
            if (str_contains(strtolower($line), 'risk') || str_contains(strtolower($line), 'delayed')
                || str_contains(strtolower($line), 'spike') || str_contains(strtolower($line), 'late')
                || str_contains(strtolower($line), 'slowdown') || str_contains(strtolower($line), 'friction')) {
                $alerts[] = $line;
            }
        }
        foreach ($anomalies as $a) {
            if (($a['severity'] ?? '') === 'high') {
                $alerts[] = (string) ($a['message'] ?? '');
            }
        }
        $alerts = array_values(array_unique(array_filter($alerts)));

        $patternMemory = LyraPattern::query()
            ->orderByDesc('occurrence_count')
            ->orderByDesc('last_seen_at')
            ->limit(20)
            ->get(['pattern_key', 'occurrence_count', 'last_seen_at', 'stability_score'])
            ->map(static fn (LyraPattern $p): array => [
                'pattern_key' => $p->pattern_key,
                'occurrence_count' => (int) $p->occurrence_count,
                'stability_score' => (float) $p->stability_score,
                'last_seen_at' => $p->last_seen_at->toIso8601String(),
            ])
            ->all();

        $executionRecent = $this->buildExecutionRecent($since);

        return [
            'timeline' => $timeline,
            'insights' => $insightList,
            'insights_detail' => $insightsDetail,
            'workforce' => $workforce,
            'metrics' => $metrics,
            'alerts' => $alerts,
            'predictions' => $predictionList,
            'predictions_detail' => $predictionsDetail,
            'scores' => $scores,
            'signals' => $signals,
            'anomalies' => $anomalies,
            'fingerprints' => [
                'failures_by_user' => $fpUser,
                'failures_by_job' => $fpJob,
                'failures_by_intent' => $fpIntent,
            ],
            'trend_summary' => $trendSummary,
            'top_risk_entities' => [
                'users' => array_slice($fpUser['top'], 0, 5),
                'jobs' => array_slice($fpJob['top'], 0, 5),
                'intents' => array_slice($fpIntent['top'], 0, 5),
            ],
            'pattern_memory' => $patternMemory,
            'execution_recent' => $executionRecent,
        ];
    }

    /**
     * Recent FlowCrew execution rows (observe-only) for Oracle / Aeron / Kairon panels.
     *
     * @return list<array<string, mixed>>
     */
    private function buildExecutionRecent(Carbon $since, int $limit = 100): array
    {
        $limit = max(1, min(200, $limit));

        $rows = LyraEvent::query()
            ->where('created_at', '>=', $since)
            ->where('event_type', LyraEventType::EXECUTION_EVENT)
            ->orderByDesc('created_at')
            ->limit($limit)
            ->get();

        $out = [];
        foreach ($rows as $row) {
            $small = is_array($row->outputs_small) ? $row->outputs_small : [];
            $meta = is_array($row->metadata) ? $row->metadata : [];
            $inputs = is_array($row->inputs) ? $row->inputs : [];
            $legacy = isset($inputs['legacy_intent']) && is_array($inputs['legacy_intent'])
                ? $inputs['legacy_intent']
                : [];
            $intentSummary = $row->intent !== '' ? (string) $row->intent : (string) ($legacy['intent'] ?? '');
            $rawSnippet = '';
            if (isset($inputs['parser_raw']) && is_string($inputs['parser_raw'])) {
                $rawSnippet = mb_substr($inputs['parser_raw'], 0, 160);
            }

            $out[] = [
                'time' => $row->created_at->toIso8601String(),
                'description' => $this->explainer->describe($row),
                'execution_status' => $row->execution_status,
                'intent' => $intentSummary,
                'entity' => $row->entity,
                'entity_id' => $row->entity_id,
                'kairon_status' => (string) ($small['kairon_status'] ?? $meta['kairon_status'] ?? ''),
                'aeron_invoked' => (bool) ($small['aeron_invoked'] ?? false),
                'flow_trace_id' => $row->flow_trace_id,
                'confidence' => $row->confidence,
                'user_message_snippet' => $rawSnippet,
            ];
        }

        return $out;
    }
}
