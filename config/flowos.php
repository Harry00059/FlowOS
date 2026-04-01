<?php

declare(strict_types=1);

return [
    /*
    | When true, FlowChat execution paths that create/update customers and jobs
    | call the internal HTTP API first (see routes under /api/v1 with flowos.internal-api).
    | On failure, execution falls back to direct service/DB code.
    */
    'use_api' => (bool) env('FLOWOS_USE_API', false),

    /*
    | Base URL for internal API calls (no trailing slash). Defaults to APP_URL.
    */
    'internal_api_base_url' => rtrim((string) env('FLOWOS_INTERNAL_API_BASE_URL', ''), '/') ?: null,
];
