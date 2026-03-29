<?php

return [
    'query_slow_ms' => (int) env('OBS_QUERY_SLOW_MS', 250),
    'request_slow_ms' => (int) env('OBS_REQUEST_SLOW_MS', 800),
];
