<?php

declare(strict_types=1);

namespace Tests\Unit\Flow;

use App\Services\Flow\FinalIntentResolver;
use PHPUnit\Framework\TestCase;

final class FinalIntentResolverTest extends TestCase
{
    public function test_unknown_with_action_becomes_action_execute(): void
    {
        $out = FinalIntentResolver::resolve([
            'intent' => 'unknown',
            'normalized_action' => 'PRINT',
            'normalized_status' => null,
        ]);
        $this->assertSame(FinalIntentResolver::INTENT_ACTION_EXECUTE, $out['intent']);
        $this->assertTrue($out['intent_resolved']);
    }

    public function test_unknown_with_status_becomes_update_status(): void
    {
        $out = FinalIntentResolver::resolve([
            'intent' => 'unknown',
            'normalized_status' => 'in_progress',
            'status' => 'In Progress',
        ]);
        $this->assertSame(FinalIntentResolver::INTENT_UPDATE_STATUS, $out['intent']);
        $this->assertTrue($out['intent_resolved']);
    }

    public function test_action_and_status_priority_update_status_keeps_both(): void
    {
        $out = FinalIntentResolver::resolve([
            'intent' => 'unknown',
            'normalized_action' => 'PRINT',
            'normalized_status' => 'done',
            'status' => 'Completed',
        ]);
        $this->assertSame(FinalIntentResolver::INTENT_UPDATE_STATUS, $out['intent']);
        $this->assertSame('PRINT', $out['normalized_action']);
        $this->assertSame('done', $out['normalized_status']);
        $this->assertTrue($out['intent_resolved']);
    }

    public function test_unknown_stays_unknown_when_no_signals(): void
    {
        $out = FinalIntentResolver::resolve([
            'intent' => 'unknown',
        ]);
        $this->assertSame('unknown', $out['intent']);
        $this->assertFalse($out['intent_resolved']);
    }

    public function test_noise_only_fuzzy_tokens_drop_hallucinated_action(): void
    {
        $out = FinalIntentResolver::resolve([
            'intent' => 'unknown',
            'normalized_action' => 'SCAN',
            'normalized_status' => null,
            'fuzzy_tokens' => ['nan', 'nan'],
        ]);
        $this->assertSame('unknown', $out['intent']);
        $this->assertFalse($out['intent_resolved']);
        $this->assertNull($out['normalized_action']);
    }
}
