<?php

declare(strict_types=1);

namespace Tests\Unit\Kairon;

use App\Support\Flow\StatusIntentNormalizer;
use App\Support\Kairon\KaironActionBridge;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class KaironActionBridgeTest extends TestCase
{
    public static function actionCases(): array
    {
        return [
            ['PRINT', 'Printing', StatusIntentNormalizer::CANONICAL_PRINTING],
            ['REPRINT', 'Printing', StatusIntentNormalizer::CANONICAL_PRINTING],
            ['FAULTY_PRINT', 'Designing', StatusIntentNormalizer::CANONICAL_DESIGNING],
            ['XEROX', 'In Progress', StatusIntentNormalizer::CANONICAL_IN_PROGRESS],
            ['SCAN', 'In Progress', StatusIntentNormalizer::CANONICAL_IN_PROGRESS],
            ['BIND', 'In Progress', StatusIntentNormalizer::CANONICAL_IN_PROGRESS],
            ['INSTALL_CCTV', 'In Progress', StatusIntentNormalizer::CANONICAL_IN_PROGRESS],
            ['SERVICE_CCTV', 'In Progress', StatusIntentNormalizer::CANONICAL_IN_PROGRESS],
            ['REPAIR_LAPTOP', 'In Progress', StatusIntentNormalizer::CANONICAL_IN_PROGRESS],
        ];
    }

    #[DataProvider('actionCases')]
    public function test_maps_action_when_status_missing(string $action, string $expectedStatus, string $expectedCanonical): void
    {
        $in = [
            'intent' => 'update_status',
            'entities' => ['job_id' => 401],
            'normalized_action' => $action,
            'confidence' => 0.9,
        ];

        $out = KaironActionBridge::mapActionToCommand($in);

        self::assertSame($expectedStatus, $out['status']);
        self::assertSame($expectedCanonical, $out['normalized_status']);
        self::assertTrue($out['action_mapped']);
        self::assertSame('update_status', $out['intent']);
    }

    public function test_skips_when_status_already_set(): void
    {
        $in = [
            'intent' => 'update_status',
            'status' => 'Completed',
            'entities' => ['job_id' => 1],
            'normalized_action' => 'PRINT',
        ];

        $out = KaironActionBridge::mapActionToCommand($in);

        self::assertSame('Completed', $out['status']);
        self::assertFalse($out['action_mapped']);
    }

    public function test_skips_payment_intents(): void
    {
        $in = [
            'intent' => 'record_payment',
            'normalized_action' => 'PRINT',
        ];

        $out = KaironActionBridge::mapActionToCommand($in);

        self::assertArrayNotHasKey('status', $out);
        self::assertFalse($out['action_mapped']);
    }

    public function test_idempotent_when_already_mapped(): void
    {
        $once = KaironActionBridge::mapActionToCommand([
            'intent' => 'update_status',
            'entities' => ['job_id' => 1],
            'normalized_action' => 'PRINT',
        ]);
        $twice = KaironActionBridge::mapActionToCommand($once);

        self::assertSame($once, $twice);
        self::assertTrue($twice['action_mapped']);
    }
}
