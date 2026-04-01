<?php

declare(strict_types=1);

namespace Tests\Unit\Flow;

use App\DTOs\Flow\FlowIntentResult;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

#[Group('flow')]
final class FlowIntentResultMutatingTest extends TestCase
{
    public function test_is_mutating_intent_type_matches_mutating_intents(): void
    {
        $this->assertTrue(FlowIntentResult::isMutatingIntentType('PAYMENT_UPDATE'));
        $this->assertTrue(FlowIntentResult::isMutatingIntentType('UPDATE_STATUS'));
        $this->assertFalse(FlowIntentResult::isMutatingIntentType('GET_INVOICES'));
        $this->assertFalse(FlowIntentResult::isMutatingIntentType('GET_ORDERS'));
    }

    public function test_read_intents_includes_get_invoices(): void
    {
        $flow = new FlowIntentResult(
            [
                ['type' => 'GET_INVOICES', 'data' => [], 'confidence' => 0.88],
            ],
            0.88,
            [],
            'fallback',
        );
        $this->assertCount(1, $flow->readIntents());
        $this->assertSame('GET_INVOICES', $flow->readIntents()[0]['type']);
    }
}
