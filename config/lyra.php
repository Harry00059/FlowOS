<?php

return [
    'enabled' => (bool) env('LYRA_ENABLED', true),

    'prediction_enabled' => (bool) env('LYRA_PREDICTION_ENABLED', true),

    'idle_threshold_minutes' => (int) env('LYRA_IDLE_THRESHOLD_MINUTES', 15),

    'overview_window_hours' => (int) env('LYRA_OVERVIEW_WINDOW_HOURS', 24),

    /** Idle events in window before insight calls activity "elevated". */
    'insight_idle_threshold' => (int) env('LYRA_INSIGHT_IDLE_THRESHOLD', 5),

    /** Raw idle_detected rows before adaptive bumps idle_spike signal. */
    'adaptive_idle_spike_threshold' => (int) env('LYRA_ADAPTIVE_IDLE_SPIKE_THRESHOLD', 3),

    'signal_decay_window_hours' => (int) env('LYRA_SIGNAL_DECAY_WINDOW_HOURS', 24),

    'default_signal_decay' => (float) env('LYRA_DEFAULT_SIGNAL_DECAY', 0.95),

    'signal_min_weight' => (float) env('LYRA_SIGNAL_MIN_WEIGHT', 0.1),

    'signal_growth_frequent' => (float) env('LYRA_SIGNAL_GROWTH_FREQUENT', 1.35),

    'signal_growth_rare' => (float) env('LYRA_SIGNAL_GROWTH_RARE', 0.85),

    'score_snapshots_retention' => (int) env('LYRA_SCORE_SNAPSHOTS_RETENTION', 500),

    'default_baseline_failure_density' => (float) env('LYRA_DEFAULT_BASELINE_FAILURE_DENSITY', 0.05),

    'dynamic_threshold_factor' => (float) env('LYRA_DYNAMIC_THRESHOLD_FACTOR', 1.4),

    'anomaly_baseline_hours' => (int) env('LYRA_ANOMALY_BASELINE_HOURS', 24),

    'anomaly_min_executions' => (int) env('LYRA_ANOMALY_MIN_EXECUTIONS', 4),

    'low_activity_threshold' => (float) env('LYRA_LOW_ACTIVITY_THRESHOLD', 12),

    'anomaly_min_events_for_activity' => (int) env('LYRA_ANOMALY_MIN_EVENTS_FOR_ACTIVITY', 8),

    'insight_baseline_hours' => (int) env('LYRA_INSIGHT_BASELINE_HOURS', 24),

    'insight_min_executions' => (int) env('LYRA_INSIGHT_MIN_EXECUTIONS', 3),

    'insight_dedupe_hours' => (int) env('LYRA_INSIGHT_DEDUPE_HOURS', 24),

    'prediction_baseline_hours' => (int) env('LYRA_PREDICTION_BASELINE_HOURS', 24),

    'prediction_min_exec' => (int) env('LYRA_PREDICTION_MIN_EXEC', 4),

    'prediction_signal_weight_floor' => (float) env('LYRA_PREDICTION_SIGNAL_WEIGHT_FLOOR', 25),

    'feedback_recurring_occurrences' => (int) env('LYRA_FEEDBACK_RECURRING_OCCURRENCES', 3),

    'feedback_dampen_noise' => (bool) env('LYRA_FEEDBACK_DAMPEN_NOISE', true),

    'feedback_noise_age_days' => (int) env('LYRA_FEEDBACK_NOISE_AGE_DAYS', 14),
];
