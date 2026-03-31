<?php

declare(strict_types=1);

namespace Tests\Unit\Flow;

use App\Services\Flow\FlowIntentService;
use Tests\TestCase;

final class IntentNegationNormalizationTest extends TestCase
{
    public function test_negation_detected_on_dont_complete(): void
    {
        $pack = app(FlowIntentService::class)->processWithNormalizedContract(
            "don't complete job 301",
            ['thread_id' => 0, 'job_id' => 301, 'user_id' => 1],
        );
        $norm = $pack['normalized'] ?? [];
        $this->assertArrayHasKey('negation_detected', $norm);
        $this->assertTrue((bool) ($norm['negation_detected'] ?? false));
    }

    public function test_negation_detected_on_never_complete(): void
    {
        $pack = app(FlowIntentService::class)->processWithNormalizedContract(
            'never complete job 303',
            ['thread_id' => 0, 'job_id' => 303, 'user_id' => 1],
        );
        $norm = $pack['normalized'] ?? [];
        $this->assertTrue((bool) ($norm['negation_detected'] ?? false));
    }
}
