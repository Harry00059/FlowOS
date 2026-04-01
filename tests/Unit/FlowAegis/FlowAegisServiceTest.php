<?php

declare(strict_types=1);

namespace Tests\Unit\FlowAegis;

use App\Services\FlowAegis\FlowAegisService;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

final class FlowAegisServiceTest extends TestCase
{
    public function test_pre_check_logs_warning_for_empty_items(): void
    {
        Log::spy();

        $aegis = new FlowAegisService;
        $aegis->preCheck(['items' => []]);

        Log::shouldHaveReceived('warning')->withArgs(function (string $message, array $context): bool {
            return $message === 'flowaegis.precheck.failed'
                && ($context['reason'] ?? '') === 'empty_items';
        });
    }

    public function test_post_check_logs_warning_when_grand_total_inconsistent(): void
    {
        Log::spy();

        $aegis = new FlowAegisService;
        $aegis->postCheck([
            'totals' => [
                'subtotal' => 100.0,
                'gst' => 18.0,
                'grand_total' => 50.0,
                'profit' => 20.0,
            ],
            'items' => [],
            'meta' => ['mode' => 'explicit_lines'],
        ]);

        Log::shouldHaveReceived('warning')->withArgs(function (string $message, array $context): bool {
            return $message === 'flowaegis.postcheck.mismatch'
                && ($context['reason'] ?? '') === 'grand_total_inconsistent';
        });
    }

    public function test_fingerprint_returns_sha256_hex_string(): void
    {
        $aegis = new FlowAegisService;
        $fp = $aegis->fingerprint(
            ['items' => [['name' => 'A', 'qty' => 1]]],
            [
                'totals' => [
                    'subtotal' => 10.0,
                    'grand_total' => 10.0,
                    'profit' => 1.0,
                ],
            ],
        );

        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $fp);
    }
}
