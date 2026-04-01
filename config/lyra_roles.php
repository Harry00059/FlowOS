<?php

return [
    'gate_enabled' => (bool) env('LYRA_ROLE_GATE_ENABLED', true),

    /*
    |--------------------------------------------------------------------------
    | Lyra role gate (interface layer before FlowChat / Kairon)
    |--------------------------------------------------------------------------
    |
    | query: true = any read/non-mutating intent allowed; or list of intent
    |        types allowed for read path (e.g. accountant finance-only).
    |
    | command: true = any mutating intent allowed; false = block all commands;
    |          or list of allowed mutating intent type names.
    |
    */
    'admin' => [
        'query' => true,
        'command' => false,
        'response_tone' => 'insights',
        'ui_hints' => ['View report', 'Check delays'],
    ],

    'employee' => [
        'query' => true,
        'command' => true,
        'response_tone' => 'tasks',
        'ui_hints' => ['Update job', 'Add order'],
    ],

    'accountant' => [
        'query' => ['GET_INVOICES'],
        'command' => ['PAYMENT_UPDATE'],
        'response_tone' => 'finance',
        'ui_hints' => ['Check payments', 'View invoices'],
    ],
];
