<?php

declare(strict_types=1);

/**
 * Legacy FlowChat intent (uppercase) → Aeron executor bucket.
 * Add new intents here only; do not hardcode routing in AeronService.
 *
 * @var array<string, 'query'|'ops'|'apex'>
 */
return [
    'GET_ORDERS' => 'query',
    'GET_PENDING' => 'query',
    'GET_INVOICES' => 'query',

    'UPDATE_STATUS' => 'ops',
    'CREATE_JOB' => 'ops',

    'CREATE_INVOICE' => 'apex',
    'CREATE_CUSTOMER' => 'apex',
    'PAYMENT_UPDATE' => 'apex',
    'FLOW_DOMAIN_ACTION' => 'apex',
];
