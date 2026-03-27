<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Voice access gate (Add Job / AI assist)
    |--------------------------------------------------------------------------
    |
    | Employees need minimum tenure plus activity in the rolling window, unless
    | employees.voice_access_override is set (admin).
    |
    */

    'tenure_days' => (int) env('VOICE_TENURE_DAYS', 30),

    'activity_window_days' => (int) env('VOICE_ACTIVITY_WINDOW_DAYS', 30),

    'min_jobs_in_window' => (int) env('VOICE_MIN_JOBS', 10),

    'min_customers_in_window' => (int) env('VOICE_MIN_CUSTOMERS', 10),

];
