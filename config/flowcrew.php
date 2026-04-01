<?php

declare(strict_types=1);

return [
    /*
    | When true, read guards, seal checks, and integrity failures block execution.
    | When false, issues are logged but execution may proceed (debug only).
    */
    'strict_mode' => env('FLOWCREW_STRICT_MODE', true),

    /*
    | When true, mutating Flowchat intents pitch a confirmation step before FlowCrew runs
    | (single-intent path matches the multi-intent bundle behaviour).
    */
    'pitch_mutations_before_execution' => env('FLOWCREW_PITCH_MUTATIONS_BEFORE_EXECUTION', true),

    /*
    | When true, HTTP mutations that passed Kairon + seal emit a FlowCrew trace and Lyra execution row
    | (same pipeline as chat, without re-invoking Aeron).
    */
    'record_ui_mutations' => env('FLOWCREW_RECORD_UI_MUTATIONS', true),

    /*
    | When true, run FlowAegis post-execution verifiers on UI-recorded mutations (stricter; enable gradually).
    */
    'aegis_post_ui_verify' => env('FLOWCREW_AEGIS_POST_UI_VERIFY', false),
];
