<?php

declare(strict_types=1);

namespace App\Services\FlowCrew\Execution\Expected;

/**
 * Shapes explainable violations from DB diff vs expected outcome (O(1), no recursion).
 */
final class FlowAegisExpectedOutcomeComparator
{
    /**
     * @param  array{changed: array<string, mixed>, missing: bool}|null  $dbDiff
     * @param  array<string, mixed>|null  $beforeState
     * @param  array<string, mixed>|null  $afterState
     * @param  array{kind: string, id: int}|null  $resolvedEntity
     * @return list<array{
     *     subtype: string,
     *     field?: string,
     *     expected?: mixed,
     *     actual?: mixed,
     *     detail?: string
     * }>
     */
    public static function violations(
        FlowAegisExpectedOutcome $expected,
        ?array $dbDiff,
        ?array $beforeState,
        ?array $afterState,
        ?array $resolvedEntity,
    ): array {
        $violations = [];

        $changed = [];
        if (is_array($dbDiff) && isset($dbDiff['changed']) && is_array($dbDiff['changed'])) {
            $changed = $dbDiff['changed'];
        }

        $beforeState = is_array($beforeState) ? $beforeState : [];
        $afterState = is_array($afterState) ? $afterState : [];

        if ($expected->expectsEntityRemoval) {
            if ($expected->expectedEntities !== [] && is_array($resolvedEntity)) {
                $id = (int) ($resolvedEntity['id'] ?? 0);
                if ($id > 0 && ! in_array($id, $expected->expectedEntities, true)) {
                    $violations[] = [
                        'subtype' => 'entity_mismatch',
                        'expected' => $expected->expectedEntities,
                        'actual' => $id,
                        'detail' => 'Resolved entity id does not match expected entities.',
                    ];
                }
            }

            if ($afterState !== []) {
                $violations[] = [
                    'subtype' => 'strict_mode_violation',
                    'detail' => 'Entity row still present after delete-domain execution.',
                ];
            }

            return $violations;
        }

        if ($expected->expectedEntities !== [] && is_array($resolvedEntity)) {
            $id = (int) ($resolvedEntity['id'] ?? 0);
            if ($id > 0 && ! in_array($id, $expected->expectedEntities, true)) {
                $violations[] = [
                    'subtype' => 'entity_mismatch',
                    'expected' => $expected->expectedEntities,
                    'actual' => $id,
                    'detail' => 'Resolved entity id does not match expected entities.',
                ];
            }
        }

        if ($expected->expectedFields === []) {
            return $violations;
        }

        $allowedExtra = array_merge(
            ['id', 'updated_at'],
            $expected->allowedExtraChanges,
        );

        foreach ($expected->expectedFields as $field => $expVal) {
            if (! is_string($field) || $field === '') {
                continue;
            }

            $beforeVal = $beforeState[$field] ?? null;
            if (self::valuesMatch($beforeVal, $expVal)) {
                continue;
            }

            if (! array_key_exists($field, $changed)) {
                $violations[] = [
                    'subtype' => 'missing_expected_change',
                    'field' => $field,
                    'expected' => $expVal,
                    'detail' => 'Expected field did not change in DB diff.',
                ];

                continue;
            }

            $afterVal = $afterState[$field] ?? null;
            if (! self::valuesMatch($afterVal, $expVal)) {
                $violations[] = [
                    'subtype' => 'field_mismatch',
                    'field' => $field,
                    'expected' => $expVal,
                    'actual' => $afterVal,
                ];
            }
        }

        foreach (array_keys($changed) as $key) {
            if (! is_string($key)) {
                continue;
            }

            if (array_key_exists($key, $expected->expectedFields)) {
                continue;
            }

            if (in_array($key, $allowedExtra, true)) {
                continue;
            }

            $subtype = $expected->strictMode ? 'strict_mode_violation' : 'unexpected_change';
            $violations[] = [
                'subtype' => $subtype,
                'field' => $key,
                'actual' => $afterState[$key] ?? null,
                'detail' => 'Field changed outside expected projection.',
            ];
        }

        return $violations;
    }

    private static function valuesMatch(mixed $a, mixed $b): bool
    {
        if ($a === $b) {
            return true;
        }

        if (is_string($a) && is_string($b)) {
            return mb_strtolower(trim($a)) === mb_strtolower(trim($b));
        }

        if (is_numeric($a) && is_numeric($b)) {
            return (string) $a === (string) $b;
        }

        return false;
    }
}
