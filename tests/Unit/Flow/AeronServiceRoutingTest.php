<?php

declare(strict_types=1);

namespace Tests\Unit\Flow;

use Tests\TestCase;

final class AeronServiceRoutingTest extends TestCase
{
    public function test_flowos_intents_config_maps_legacy_intents_to_buckets(): void
    {
        $map = require __DIR__.'/../../../config/flowos_intents.php';

        $this->assertSame('query', $map['GET_ORDERS']);
        $this->assertSame('query', $map['GET_PENDING']);
        $this->assertSame('query', $map['GET_INVOICES']);
        $this->assertSame('ops', $map['UPDATE_STATUS']);
        $this->assertSame('ops', $map['CREATE_JOB']);
        $this->assertSame('apex', $map['CREATE_INVOICE']);
        $this->assertSame('apex', $map['CREATE_CUSTOMER']);
        $this->assertSame('apex', $map['PAYMENT_UPDATE']);
        $this->assertSame('apex', $map['FLOW_DOMAIN_ACTION']);
    }

    public function test_app_merges_flowos_intents_config(): void
    {
        $map = config('flowos_intents');
        $this->assertIsArray($map);
        $this->assertArrayHasKey('CREATE_CUSTOMER', $map);
        $this->assertSame('apex', $map['CREATE_CUSTOMER']);
    }
}
