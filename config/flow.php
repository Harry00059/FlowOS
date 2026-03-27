<?php

return [
    'data_cutoff_date' => env('DATA_CUTOFF_DATE', '2024-01-01'),

    /*
    | MySQL/MariaDB session time zone (e.g. +05:30 for IST). Mirrors legacy mysqli
    | SET time_zone after connect. Leave empty to skip.
    */
    'db_session_timezone' => env('DB_TIMEZONE'),

    /*
    | Optional path prefix for subdirectory deploys (e.g. /sstos). Overrides APP_URL path
    | when set. Used by App\Support\SstUrl (legacy sst_web_path_prefix / sst_asset_href).
    */
    'asset_path_prefix' => env('SST_ASSET_PATH_PREFIX', ''),

    /*
    | Absolute path to legacy flowchat/push_lib.php (defines fc_send_push). Used by flowchat:daily-briefing.
    */
    'flowchat_push_lib' => env('FLOWCHAT_PUSH_LIB', ''),

    /*
    | Optional legacy flowchat/config.php (constants) before loading push_lib for fc_push_new_message etc.
    */
    'flowchat_config_php' => env('FLOWCHAT_CONFIG_PHP', ''),

    /*
    | Daily time (H:i) for flowchat:followup-reminders (legacy 15 9 * * *).
    */
    'followup_reminders_at' => env('FLOWCHAT_FOLLOWUP_REMINDERS_AT', '09:15'),

    /*
    | Hour (0–23) for scheduler; default 08:00 app timezone.
    */
    'flowchat_daily_briefing_hour' => (int) env('FLOWCHAT_DAILY_BRIEFING_HOUR', 8),

    /*
    | Time (H:i) on the 1st of each month for expenses:rollup-monthly (legacy 30 6 1 * *).
    */
    'expense_summary_monthly_at' => env('EXPENSE_SUMMARY_MONTHLY_AT', '06:30'),

    /*
    | HMAC secret for legacy pdf_share_token / pdf_share_verify (WhatsApp PDF links).
    | Falls back to credentials.encryption_key then a dev default — set PDF_SHARE_SECRET in production.
    */
    'pdf_share_secret' => env('PDF_SHARE_SECRET', ''),
];
