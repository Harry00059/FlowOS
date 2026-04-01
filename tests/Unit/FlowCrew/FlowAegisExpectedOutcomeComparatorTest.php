<?php

declare(strict_types=1);

namespace Tests\Unit\FlowCrew;

use App\Services\FlowCrew\Execution\Expected\FlowAegisExpectedOutcome;
use App\Services\FlowCrew\Execution\Expected\FlowAegisExpectedOutcomeComparator;
use Tests\TestCase;

final class FlowAegisExpectedOutcomeComparatorTest extends TestCase
{
    public function test_missing_expected_change_when_field_not_in_diff(): void
    {
        $expected = new FlowAegisExpectedOutcome([7], ['status' => 'Completed']);
        $diff = ['changed' => ['total_amount' => 100.0], 'missing' => false];
        $before = ['id' => 7, 'status' => 'Pending'];
        $after = ['id' => 7, 'status' => 'Pending', 'total_amount' => 100.0];

        $v = FlowAegisExpectedOutcomeComparator::violations(
            $expected,
            $diff,
            $before,
            $after,
            ['kind' => 'job', 'id' => 7],
        );

        self::assertNotEmpty($v);
        self::assertSame('missing_expected_change', $v[0]['subtype'] ?? null);
    }

    public function test_field_mismatch_when_diff_value_wrong(): void
    {
        $expected = new FlowAegisExpectedOutcome([7], ['status' => 'Completed']);
        $diff = ['changed' => ['status' => 'Ready'], 'missing' => false];
        $before = ['id' => 7, 'status' => 'In Progress'];
        $after = ['id' => 7, 'status' => 'Ready'];

        $v = FlowAegisExpectedOutcomeComparator::violations(
            $expected,
            $diff,
            $before,
            $after,
            ['kind' => 'job', 'id' => 7],
        );

        self::assertNotEmpty($v);
        self::assertSame('field_mismatch', $v[0]['subtype'] ?? null);
    }

    public function test_no_violation_when_before_already_matches_expected(): void
    {
        $expected = new FlowAegisExpectedOutcome([7], ['status' => 'Completed']);
        $diff = ['changed' => [], 'missing' => false];
        $before = ['id' => 7, 'status' => 'Completed'];
        $after = ['id' => 7, 'status' => 'Completed'];

        $v = FlowAegisExpectedOutcomeComparator::violations(
            $expected,
            $diff,
            $before,
            $after,
            ['kind' => 'job', 'id' => 7],
        );

        self::assertSame([], $v);
    }

    public function test_deletion_expects_empty_after_state(): void
    {
        $expected = new FlowAegisExpectedOutcome(
            [99],
            expectedFields: [],
            allowedExtraChanges: [],
            strictMode: true,
            expectsEntityRemoval: true,
        );
        $diff = ['changed' => [], 'missing' => true];
        $v = FlowAegisExpectedOutcomeComparator::violations(
            $expected,
            $diff,
            [],
            [],
            ['kind' => 'job', 'id' => 99],
        );

        self::assertSame([], $v);
    }
}
