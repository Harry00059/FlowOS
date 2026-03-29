<?php

declare(strict_types=1);

namespace Tests\Unit\FlowLogos;

use App\Services\FlowLogos\ConfidenceEngine;
use Tests\TestCase;

final class ConfidenceEngineTest extends TestCase
{
    public function test_score_is_zero_for_ignored_messages(): void
    {
        $engine = new ConfidenceEngine();
        $score = $engine->score('ignore', ['intent' => 'issue_invoice', 'score' => 80, 'unknown_words' => []]);

        $this->assertSame(0, $score);
    }

    public function test_score_penalizes_unknown_words(): void
    {
        $engine = new ConfidenceEngine();

        $high = $engine->score('actionable', ['intent' => 'issue_invoice', 'score' => 80, 'unknown_words' => []]);
        $low = $engine->score('actionable', ['intent' => 'issue_invoice', 'score' => 80, 'unknown_words' => ['foo', 'bar']]);

        $this->assertGreaterThan($low, $high);
    }
}
