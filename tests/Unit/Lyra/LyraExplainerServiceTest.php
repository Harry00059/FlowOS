<?php

declare(strict_types=1);

namespace Tests\Unit\Lyra;

use App\Models\LyraEvent;
use App\Services\Lyra\LyraExplainerService;
use PHPUnit\Framework\TestCase;

final class LyraExplainerServiceTest extends TestCase
{
    public function test_describes_job_status(): void
    {
        $svc = new LyraExplainerService;
        $e = new LyraEvent;
        $e->forceFill([
            'event_type' => 'job_status_updated',
            'intent' => 'UPDATE_STATUS',
            'entity_id' => 42,
            'inputs' => ['old_status' => 'Pending', 'new_status' => 'Printing'],
            'execution_status' => 'success',
        ]);

        self::assertStringContainsString('#42', $svc->describe($e));
        self::assertStringContainsString('Pending', $svc->describe($e));
    }

    public function test_describes_execution_blocked(): void
    {
        $svc = new LyraExplainerService;
        $e = new LyraEvent;
        $e->forceFill([
            'event_type' => 'execution_event',
            'intent' => 'CREATE_INVOICE',
            'execution_status' => 'blocked',
        ]);

        self::assertStringContainsString('blocked', strtolower($svc->describe($e)));
    }
}
