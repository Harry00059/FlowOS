<?php

declare(strict_types=1);

namespace App\Support\Smoke;

use App\Models\Employee;

/**
 * One row for hardcore stress JSON (harness only).
 */
final class KaironHardcoreStressOutput
{
    /**
     * @param  array<string, mixed>  $builderRow
     * @param  array<string, mixed>  $stressMeta
     */
    public static function buildRow(
        Employee $employee,
        string $employeeKey,
        array $stressMeta,
        array $builderRow,
        array $payload,
        int $httpStatus,
    ): array {
        $data = isset($payload['data']) && is_array($payload['data']) ? $payload['data'] : [];
        $norm = isset($data['normalized']) && is_array($data['normalized']) ? $data['normalized'] : [];

        $fc = isset($data['flowchat_control']) && is_array($data['flowchat_control'])
            ? $data['flowchat_control']
            : (isset($builderRow['flowchat_control']) && is_array($builderRow['flowchat_control'])
                ? $builderRow['flowchat_control'] : []);
        $er = isset($data['entity_resolution']) && is_array($data['entity_resolution'])
            ? $data['entity_resolution']
            : (isset($builderRow['entity_resolution']) && is_array($builderRow['entity_resolution'])
                ? $builderRow['entity_resolution'] : []);
        $kr = isset($builderRow['kairon']) && is_array($builderRow['kairon']) ? $builderRow['kairon'] : [];
        $ex = isset($builderRow['execution']) && is_array($builderRow['execution']) ? $builderRow['execution'] : [];
        $fs = isset($builderRow['final_state']) && is_array($builderRow['final_state']) ? $builderRow['final_state'] : [];
        $err = isset($builderRow['errors']) && is_array($builderRow['errors']) ? $builderRow['errors'] : [];

        $learningTop = isset($data['learning_logged']) && $data['learning_logged'] === true;
        $learningNorm = isset($norm['learning_logged']) && $norm['learning_logged'] === true;
        $learningLogged = $learningTop || $learningNorm;

        $fuzzy = isset($norm['fuzzy_tokens']) && is_array($norm['fuzzy_tokens'])
            ? array_values(array_map('strval', $norm['fuzzy_tokens'])) : [];

        $row = [
            'index' => (int) ($stressMeta['index'] ?? 0),
            'category' => (string) ($stressMeta['category'] ?? ''),
            'employee' => $employeeKey,
            'division' => DivisionSmokeFixture::employeeDivisionCode($employee),
            'input' => (string) ($stressMeta['input'] ?? ($builderRow['input'] ?? '')),
            'http_status' => $httpStatus,
            'response_type' => (string) ($payload['type'] ?? ''),
            'requires_confirmation' => isset($data['requires_confirmation']) ? (bool) $data['requires_confirmation'] : false,
            'flowchat_control' => $fc,
            'normalized' => [
                'status' => isset($norm['status']) ? (is_scalar($norm['status']) ? (string) $norm['status'] : '') : '',
                'normalized_status' => isset($norm['normalized_status']) ? (is_scalar($norm['normalized_status']) ? (string) $norm['normalized_status'] : '') : '',
                'normalized_action' => isset($norm['normalized_action']) && is_string($norm['normalized_action']) ? $norm['normalized_action'] : '',
                'fuzzy_tokens' => $fuzzy,
            ],
            'entity_resolution' => $er,
            'kairon' => $kr,
            'execution' => $ex,
            'final_state' => $fs,
            'learning_logged' => $learningLogged,
            'errors' => self::normalizeErrors($err),
            'duration_ms' => isset($builderRow['duration_ms']) ? (int) $builderRow['duration_ms'] : 0,
        ];

        $row['validation'] = KaironHardcoreStressValidator::validate($row, (string) $row['category']);

        return $row;
    }

    /**
     * @param  list<mixed>  $err
     * @return list<array<string, mixed>>
     */
    private static function normalizeErrors(array $err): array
    {
        $out = [];
        foreach ($err as $e) {
            if (is_array($e)) {
                $out[] = $e;
            }
        }

        return $out;
    }
}
