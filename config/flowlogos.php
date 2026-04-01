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

    /*
    |--------------------------------------------------------------------------
    | FlowChat command phrases (sync path)
    |--------------------------------------------------------------------------
    |
    | Maps casual text to GET_ORDERS, GET_PENDING, or UPDATE_STATUS. Intent
    | names must stay aligned with IntentValidator / AeronService executors.
    |
    */
    'flowchat_list_orders' => [
        'show orders',
        'list orders',
        'my orders',
        'open orders',
        'recent orders',
        'view orders',
        'what orders',
    ],

    'flowchat_pending_orders' => [
        'pending orders',
        'show pending',
        'list pending',
        'my pending',
        'pending jobs',
        'open pending',
    ],

    'flowchat_list_invoices' => [
        'show invoices',
        'list invoices',
        'my invoices',
        'view invoices',
        'recent invoices',
        'open invoices',
        'what invoices',
    ],

    'flowchat_update_verbs' => [
        'mark',
        'set',
        'update',
        'change',
        'move',
    ],

    /*
    |--------------------------------------------------------------------------
    | Status synonyms → canonical job status (see sst_job_allowed_statuses)
    |--------------------------------------------------------------------------
    */
    'flowchat_status_synonyms' => [
        'pending' => 'Pending',
        'diagnosing' => 'Diagnosing',
        'in progress' => 'In Progress',
        'in-progress' => 'In Progress',
        'progress' => 'In Progress',
        'working' => 'In Progress',
        'ready' => 'Ready',
        'on hold' => 'On Hold',
        'on-hold' => 'On Hold',
        'hold' => 'On Hold',
        'completed' => 'Completed',
        'complete' => 'Completed',
        'done' => 'Completed',
        'delivered' => 'Delivered',
        'cancelled' => 'Cancelled',
        'canceled' => 'Cancelled',
    ],

    'noise_keywords' => ['ok', 'okay', 'thanks', 'thank you', 'noted', '👍', '👌'],
];
