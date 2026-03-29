<?php

declare(strict_types=1);

namespace Tests\Unit\FlowLogos;

use App\Services\FlowLogos\ActionSafetyGuard;
use Tests\TestCase;

final class ActionSafetyGuardTest extends TestCase
{
    public function test_guard_blocks_missing_intent(): void
    {
        $guard = new ActionSafetyGuard();
        $result = $guard->check('suggestion', ['intent' => null, 'unknown_words' => []]);

        $this->assertFalse($result['allowed']);
        $this->assertContains('intent_not_detected', $result['reasons']);
    }

    public function test_guard_blocks_auto_mode_with_unknown_words(): void
    {
        $guard = new ActionSafetyGuard();
        $result = $guard->check('auto', ['intent' => 'mark_paid', 'unknown_words' => ['ramesh']]);

        $this->assertFalse($result['allowed']);
        $this->assertContains('unresolved_vocabulary', $result['reasons']);
    }
}
