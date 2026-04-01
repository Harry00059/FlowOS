<?php

declare(strict_types=1);
use App\Services\FlowAegis\FlowAegisService;
use App\Services\FlowCrew\FlowAegis;
use App\Services\FlowCrew\FlowCrewTrace;

return [
    /**
     * When false, FlowAegis skips detectors, verifiers, DB guard, and expected-outcome checks
     * (Kairon/Aeron otherwise unchanged). Use for A/B smoke comparison only.
     */
    'enabled' => (bool) env('FLOWAEGIS_ENABLED', true),

    /**
     * Enforcement mode for Kairon oversight (pre-execution, approved decisions only):
     * - observe: advisory trace only (legacy; no gate change)
     * - soft: escalate to {@see KaironDecision::STATUS_REQUIRES_CONFIRMATION} when risk triggers
     * - strict: reserved for future hard blocks; currently behaves like observe (no hard blocks)
     */
    'mode' => (string) env('FLOWAEGIS_MODE', 'observe'),

    /**
     * When true, pre/post DB snapshot and diff timings (ms) are stored on {@see FlowCrewTrace::$flowAegisPerf}.
     */
    'record_performance' => (bool) env('FLOWAEGIS_RECORD_PERF', false),

    /** Injects FlowCrew trace + FlowAegis result into JSON (console smoke runs only; see FlowChatController). */
    'smoke_capture' => (bool) env('FLOWAEGIS_SMOKE_CAPTURE', false),

    /** Merge flow_aegis + flow_aegis_summary into FlowChat JSON payloads (disable in tight API responses). */
    'attach_to_flowchat_responses' => (bool) env('FLOWAEGIS_ATTACH_TO_FLOWCHAT', true),

    /** Flag a scenario as slow when total request latency exceeds this (milliseconds). */
    'smoke_latency_warn_ms' => (float) env('FLOWAEGIS_SMOKE_LATENCY_WARN_MS', 2500),

    /** Margin % (revenue vs cost) above which FlowAegis flags economic_anomaly pre/post guard. */
    'economic_margin_pct_threshold' => (float) env('FLOWAEGIS_ECONOMIC_MARGIN_PCT_THRESHOLD', 70),

    /**
     * When true, {@see FlowAegis::applyLastMileIntervention} attaches post-execution
     * advisory payloads only (no Kairon override; execution result is unchanged).
     */
    'last_mile_enforcement' => (bool) env('FLOWAEGIS_LAST_MILE', true),

    /**
     * FlowApex guard ({@see FlowAegisService}): when true,
     * pre/post/drift violations throw {@see RuntimeException} after logging.
     */
    'strict' => (bool) env('FLOWAEGIS_APEX_STRICT', false),

    /** Floating tolerance (rupees) for FlowApex Apex postCheck + drift detection. */
    'tolerance' => (float) env('FLOWAEGIS_APEX_TOLERANCE', 0.5),
];
