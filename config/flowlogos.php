<?php

return [
    /*
    |--------------------------------------------------------------------------
    | FlowLogos toggle
    |--------------------------------------------------------------------------
    |
    | Keep disabled by default so existing FlowChat behavior remains untouched.
    |
    */
    'enabled' => (bool) env('FLOWLOGOS_ENABLED', false),

    /*
    |--------------------------------------------------------------------------
    | Runtime mode
    |--------------------------------------------------------------------------
    |
    | Supported: log_only, suggestion, assist, auto
    |
    */
    'mode' => env('FLOWLOGOS_MODE', 'log_only'),

    /*
    |--------------------------------------------------------------------------
    | Queue
    |--------------------------------------------------------------------------
    */
    'queue' => env('FLOWLOGOS_QUEUE', 'flowlogos-core'),
    'ingest_limit' => (int) env('FLOWLOGOS_INGEST_LIMIT', 200),
    'ingest_lock_seconds' => (int) env('FLOWLOGOS_INGEST_LOCK_SECONDS', 55),

    /*
    |--------------------------------------------------------------------------
    | Audit persistence
    |--------------------------------------------------------------------------
    */
    'persist_to_db' => (bool) env('FLOWLOGOS_PERSIST_TO_DB', true),

    /*
    |--------------------------------------------------------------------------
    | Lightweight vocab bootstrap
    |--------------------------------------------------------------------------
    |
    | These keywords are intentionally small and safe defaults. They can be
    | replaced later by DB-backed dictionaries.
    |
    */
    'intent_keywords' => [
        'start_printing' => ['start printing', 'begin printing', 'print job'],
        'issue_invoice' => ['issue invoice', 'create invoice', 'send invoice'],
        'mark_paid' => ['mark paid', 'payment received', 'invoice paid'],
    ],

    'noise_keywords' => ['ok', 'okay', 'thanks', 'thank you', 'noted', '👍', '👌'],
];
