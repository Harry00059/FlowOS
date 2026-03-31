<?php

declare(strict_types=1);

namespace Tests\Unit\Flow;

use App\Services\Flow\FlowCalcService;
use PHPUnit\Framework\TestCase;

final class FlowCalcServiceTest extends TestCase
{
    private function svc(): FlowCalcService
    {
        return new FlowCalcService;
    }

    public function test_distribute_margin_vendor_weighted_and_last_line_fix(): void
    {
        $items = [
            ['name' => 'DVR', 'qty' => 1, 'vendor_price' => 1000],
            ['name' => 'Cable', 'qty' => 2, 'vendor_price' => 100],
        ];
        $r = $this->svc()->distributeMargin($items, 20.0, 'simple');
        $this->assertSame(1200.0, $r['vendor_total']);
        $this->assertSame(240.0, $r['profit_amount']);
        $this->assertSame(1440.0, $r['final_total']);
        $sum = 0.0;
        foreach ($r['items'] as $row) {
            $sum += (float) $row['line_total'];
        }
        $this->assertSame(1440.0, round($sum, 2));
    }

    public function test_calculate_cctv_quote_derives_camera_count(): void
    {
        $items = [
            ['name' => 'IP Camera', 'qty' => 2, 'line_total' => 10000.0],
        ];
        $r = $this->svc()->calculateCCTVQuote($items, null);
        $this->assertSame(2.0, $r['camera_count']);
        $this->assertSame(500.0, $r['installation']);
        $this->assertSame(1300.0, $r['configuration']);
        $this->assertSame(10000.0, $r['hardware_total']);
        $this->assertSame(1800.0, $r['service_total']);
        $this->assertSame(11800.0, $r['grand_total']);
    }

    public function test_calculate_invoice_merges_margin_and_cctv(): void
    {
        $items = [
            ['name' => 'IP Camera', 'qty' => 1, 'vendor_price' => 5000],
        ];
        $r = $this->svc()->calculateInvoice($items, 10.0, null, 'simple');
        $this->assertGreaterThan(0, $r['cctv']['camera_count'] ?? 0);
        $this->assertStringContainsString('Camera Installation', (string) $r['items'][count($r['items']) - 2]['name']);
    }

    public function test_merge_margin_engine_shape_with_cctv(): void
    {
        $margin = [
            'items' => [
                ['name' => 'Dome camera', 'qty' => 1, 'vendor_price' => 100, 'selling_price' => 120, 'line_total' => 120, 'margin_pct' => 20],
            ],
            'vendor_total' => 100.0,
            'final_total' => 120.0,
            'profit_amount' => 20.0,
            'achieved_pct' => 20.0,
            'iterations' => 3,
        ];
        $packed = $this->svc()->mergeMarginEngineResultWithCctv($margin);
        $this->assertNotNull($packed['addon']);
        $this->assertSame(250.0, $packed['addon']['install']);
        $this->assertSame(1050.0, $packed['addon']['config']);
        $this->assertSame(1420.0, round((float) $packed['result']['final_total'], 2));
        $this->assertCount(3, $packed['result']['items']);
    }
}
