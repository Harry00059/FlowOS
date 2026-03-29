<?php

return [
    'risk_block_threshold' => (int) env('SECURITY_RISK_BLOCK_THRESHOLD', 90),
    'require_new_device_approval' => (bool) env('SECURITY_REQUIRE_NEW_DEVICE_APPROVAL', true),
    'device_approval_ttl_days' => (int) env('SECURITY_DEVICE_APPROVAL_TTL_DAYS', 30),
];
