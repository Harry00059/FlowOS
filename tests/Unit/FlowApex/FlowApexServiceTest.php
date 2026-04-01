<?php

declare(strict_types=1);

namespace Tests\Unit\FlowApex;

use App\Services\Flow\FlowCalcService;
use App\Services\FlowAegis\FlowAegisService;
use App\Services\FlowApex\FlowApexService;
use App\Services\InvoiceBalancer;
use App\Services\MarginEngine;
use InvalidArgumentException;
use Tests\TestCase;

final class FlowApexServiceTest extends TestCase
{
    private function apex(): FlowApexService
    {
        return new FlowApexService(
            new FlowCalcService,
            new MarginEngine(new InvoiceBalancer),
            new InvoiceBalancer,
            new FlowAegisService,
        );
    }

    public function test_explicit_lines_matches_invoice_service_style_totals(): void
    {
        $r = $this->apex()->calculateInvoice([
            'mode' => 'explicit_lines',
            'gst_type' => '18_added',
            'items' => [
                ['name' => 'A', 'qty' => 2, 'vendor' => 10, 'selling' => 15],
            ],
        ]);

        $this->assertSame('explicit_lines', (string) ($r['meta']['mode'] ?? ''));
        $this->assertSame('flowapex', (string) ($r['meta']['source'] ?? ''));
        $this->assertArrayHasKey('fingerprint', $r['meta']);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', (string) ($r['meta']['fingerprint'] ?? ''));

        $t = $r['totals'];
        $this->assertEqualsWithDelta(30.0, (float) $t['subtotal'], 0.00001);
        $this->assertEqualsWithDelta(5.4, (float) $t['gst'], 0.00001);
        $this->assertEqualsWithDelta(35.4, (float) $t['grand_total'], 0.00001);
        $this->assertEqualsWithDelta(10.0, (float) $t['profit'], 0.00001);

        $this->assertCount(1, $r['items']);
        $this->assertSame('A', (string) ($r['items'][0]['name'] ?? ''));
        $this->assertEqualsWithDelta(30.0, (float) ($r['items'][0]['line_total'] ?? 0), 0.00001);
    }

    public function test_explicit_lines_gst_deducted_like_invoice_service(): void
    {
        $r = $this->apex()->calculateInvoice([
            'gst_type' => '18_deducted',
            'items' => [
                ['name' => 'X', 'quantity' => 1, 'vendor_price' => 100, 'selling_price' => 118],
            ],
        ]);

        $t = $r['totals'];
        $this->assertEqualsWithDelta(118.0, (float) $t['subtotal'], 0.00001);
        $expectedGst = 118.0 - (118.0 / 1.18);
        $this->assertEqualsWithDelta($expectedGst, (float) $t['gst'], 0.00001);
        $this->assertEqualsWithDelta(118.0, (float) $t['grand_total'], 0.00001);
    }

    public function test_explicit_lines_parity_mirror_has_no_mismatch(): void
    {
        $data = [
            'gst_type' => '18_added',
            'items' => [
                ['name' => 'A', 'qty' => 1, 'vendor' => 5, 'selling' => 12],
                ['name' => 'B', 'qty' => 3, 'vendor' => 1, 'selling' => 4],
            ],
        ];
        $mismatch = $this->apex()->debugParityExplicitPrimaryVersusFrozenMirror($data);
        $this->assertNull($mismatch);
    }

    public function test_margin_percent_delegates_to_flow_calc_service(): void
    {
        $r = $this->apex()->calculateInvoice([
            'mode' => 'margin_percent',
            'gst_type' => 'none',
            'profit_percent' => 20,
            'items' => [
                ['name' => 'Part', 'qty' => 1, 'vendor_price' => 100],
            ],
        ]);

        $this->assertSame('margin_percent', (string) ($r['meta']['mode'] ?? ''));
        $this->assertEqualsWithDelta(120.0, (float) $r['totals']['subtotal'], 0.00001);
        $this->assertEqualsWithDelta(20.0, (float) $r['totals']['profit'], 0.00001);
    }

    public function test_margin_percent_requires_profit_percent(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->apex()->calculateInvoice([
            'mode' => 'margin_percent',
            'items' => [
                ['name' => 'Part', 'qty' => 1, 'vendor_price' => 10],
            ],
        ]);
    }
}
