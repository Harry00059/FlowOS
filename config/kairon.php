<?php

declare(strict_types=1);

return [

    'strict' => filter_var(env('KAIRON_STRICT', true), FILTER_VALIDATE_BOOL),

    /** @deprecated use strict_mode */
    'strict_mode' => filter_var(env('KAIRON_STRICT_MODE', true), FILTER_VALIDATE_BOOL),

    'block_iona_warn_for_chat' => filter_var(env('KAIRON_BLOCK_IONA_WARN_CHAT', true), FILTER_VALIDATE_BOOL),

    /**
     * IONA warn: maps reason_code / prediction category → allow | confirm | block
     * (loss_invoice aliases loss_making_invoice from IONA.)
     */
    'warn_policy' => [
        'overpayment' => env('KAIRON_WARN_OVERPAYMENT', 'confirm'),
        'low_margin' => env('KAIRON_WARN_LOW_MARGIN', 'allow'),
        'loss_making_invoice' => env('KAIRON_WARN_LOSS', 'block'),
        'loss_invoice' => env('KAIRON_WARN_LOSS_INVOICE', 'block'),
    ],

    /**
     * multi_intent_mode: loose | strict
     * strict = preflight all; any failure blocks execution of all.
     */
    'multi_intent_mode' => env('KAIRON_MULTI_INTENT_MODE', 'strict'),

    /** Log channel for KaironDecisionLogger (Laravel channel name). */
    'log_channel' => env('KAIRON_LOG_CHANNEL', 'stack'),

    /** Max attempts per window for rate limiting (per user + command class). */
    'rate_limit_max_attempts' => (int) env('KAIRON_RATE_LIMIT_MAX', 600),

    /** Rate limit decay minutes. */
    'rate_limit_decay_minutes' => (int) env('KAIRON_RATE_LIMIT_DECAY', 1),

];
