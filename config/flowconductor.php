<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Blocked engines (FlowConductor control layer)
    |--------------------------------------------------------------------------
    |
    | When an engine name appears here, the conductor returns type "blocked"
    | after that step instead of continuing the pipeline.
    |
    */
    'blocked_engines' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('FLOWCONDUCTOR_BLOCKED_ENGINES', ''))
    ))),

];
