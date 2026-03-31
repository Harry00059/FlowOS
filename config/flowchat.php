<?php

return [
    'enabled' => (bool) env('FLOWCHAT_ENABLED', false),

    /*
    |--------------------------------------------------------------------------
    | FlowCalc (advisory financial validation in job chat)
    |--------------------------------------------------------------------------
    */
    'flow_calc' => [
        'default_target_margin_pct' => (float) env('FLOWCHAT_FLOW_CALC_MARGIN_PCT', 20),
    ],
];
