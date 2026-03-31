<?php

declare(strict_types=1);

namespace App\Support\Smoke;

use App\Models\Employee;

/**
 * Maps extended smoke rows to the division test log contract.
 */
final class KaironDivisionSmokeRecordFormatter
{
    /**
     * @param  array<string, mixed>  $builderRow  Output of {@see KaironSmokeRecordBuilder::build}
     * @return array{
     *     employee: string,
     *     division: string,
     *     input: string,
     *     flowchat_control: array<string, mixed>,
     *     entity_resolution: array<string, mixed>,
     *     kairon: array<string, mixed>,
     *     execution: array<string, mixed>,
     *     final_state: array<string, mixed>,
     *     errors: list<array<string, mixed>>
     * }
     */
    public static function format(string $employeeKey, Employee $emp, string $input, array $builderRow): array
    {
        $fc = isset($builderRow['flowchat_control']) && is_array($builderRow['flowchat_control'])
            ? $builderRow['flowchat_control'] : [];
        $er = isset($builderRow['entity_resolution']) && is_array($builderRow['entity_resolution'])
            ? $builderRow['entity_resolution'] : [];
        $kr = isset($builderRow['kairon']) && is_array($builderRow['kairon']) ? $builderRow['kairon'] : [];
        $ex = isset($builderRow['execution']) && is_array($builderRow['execution']) ? $builderRow['execution'] : [];
        $fs = isset($builderRow['final_state']) && is_array($builderRow['final_state']) ? $builderRow['final_state'] : [];
        $err = isset($builderRow['errors']) && is_array($builderRow['errors']) ? $builderRow['errors'] : [];

        return [
            'employee' => $employeeKey,
            'division' => DivisionSmokeFixture::employeeDivisionCode($emp),
            'input' => $input,
            'flowchat_control' => $fc,
            'entity_resolution' => $er,
            'kairon' => $kr,
            'execution' => $ex,
            'final_state' => $fs,
            'errors' => self::normalizeErrors($err),
        ];
    }

    /**
     * @param  list<mixed>  $err
     * @return list<array<string, mixed>>
     */
    private static function normalizeErrors(array $err): array
    {
        $out = [];
        foreach ($err as $row) {
            if (is_array($row)) {
                $out[] = $row;
            }
        }

        return $out;
    }

    /**
     * True when FlowChat / domain denied access to the resolved job for this employee.
     */
    public static function isAccessDeniedMessage(string $text): bool
    {
        $t = strtolower($text);

        return str_contains($t, 'access denied');
    }
}
