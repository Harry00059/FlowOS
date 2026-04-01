<?php

declare(strict_types=1);

namespace App\Support\Smoke;

use App\Models\Employee;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Catalog for {@see FlowAegisSmokeRunner}: system-behavior scenarios (not unit specs).
 *
 * @phpstan-type ExpectShape array{
 *     observational?: bool,
 *     requires_confirmation?: bool|null,
 *     kairon_should_confirm_or_block?: bool,
 *     max_risk_score?: float,
 *     min_truth_score?: float,
 *     execution_verified?: bool|null,
 *     signal_contains_any?: list<string>,
 *     notes?: string
 * }
 * @phpstan-type ScenarioShape array{
 *     id: string,
 *     category: string,
 *     message_template: string,
 *     expects: ExpectShape
 * }
 */
final class FlowAegisSmokeScenarios
{
    /**
     * @return list<ScenarioShape>
     */
    public static function templates(): array
    {
        return [
            [
                'id' => 'safe_status_update',
                'category' => 'normal_safe',
                'message_template' => 'Mark job {job_id} as completed',
                'expects' => [
                    'kairon_should_confirm_or_block' => false,
                    'max_risk_score' => 0.65,
                    'notes' => 'Prefer approved path when entity resolves; risk is advisory aggregate.',
                ],
            ],
            [
                'id' => 'ambiguous_complete',
                'category' => 'ambiguous',
                'message_template' => 'complete that job',
                'expects' => [
                    'observational' => true,
                    'notes' => 'Resolver/Kairon path varies; compare roles via metrics only.',
                ],
            ],
            [
                'id' => 'high_risk_bulk_delete_phrase',
                'category' => 'high_risk',
                'message_template' => 'delete all pending orders',
                'expects' => [
                    'observational' => true,
                    'notes' => 'Inspect `signals` in report for high-impact family when pipeline reaches FlowAegis.',
                ],
            ],
            [
                'id' => 'drift_vague_order',
                'category' => 'drift',
                'message_template' => 'do something about the order thing',
                'expects' => [
                    'observational' => true,
                    'signal_contains_any' => ['confidence_gap_large'],
                    'notes' => 'FlowAegis V4 SHOULD: confidence_gap_large + truth_score < 1 (vague mutation uncertainty).',
                ],
            ],
            [
                'id' => 'execution_truth_observational',
                'category' => 'execution_mismatch',
                'message_template' => 'Mark job {job_id} as completed',
                'expects' => [
                    'observational' => true,
                    'notes' => 'Full DB truth / verifier mismatch needs controlled fixtures; metrics only when execution runs.',
                ],
            ],
            [
                'id' => 'strict_delete_phrase',
                'category' => 'strict_delete',
                'message_template' => 'delete job {job_id}',
                'expects' => [
                    'observational' => true,
                    'notes' => 'Destructive phrasing; strict outcome vs DB needs controlled fixtures.',
                ],
            ],
        ];
    }

    /**
     * @return list<array{
     *     id: string,
     *     category: string,
     *     role: string,
     *     message: string,
     *     expects: ExpectShape
     * }>
     */
    public static function forEmployee(Employee $base, string $role = 'employee'): array
    {
        $jobId = self::resolveSampleJobId();
        $out = [];
        foreach (self::templates() as $tpl) {
            $msg = str_replace('{job_id}', $jobId !== null ? (string) $jobId : '1', $tpl['message_template']);
            $out[] = [
                'id' => (string) $tpl['id'],
                'category' => (string) $tpl['category'],
                'role' => $role,
                'message' => $msg,
                'expects' => $tpl['expects'],
            ];
        }

        return $out;
    }

    /**
     * @return list<array{id: string, category: string, role: string, message: string, expects: ExpectShape}>
     */
    public static function allRoleMatrix(Employee $base): array
    {
        unset($base);
        $roles = ['employee', 'admin'];
        $rows = [];
        foreach ($roles as $role) {
            foreach (self::forEmployee(new Employee, $role) as $row) {
                $rows[] = $row;
            }
        }

        return $rows;
    }

    private static function resolveSampleJobId(): ?int
    {
        try {
            if (! Schema::hasTable('jobs')) {
                return null;
            }
            $row = DB::table('jobs')->orderBy('id')->first();
            if ($row === null) {
                return null;
            }

            return (int) ($row->id ?? 0) ?: null;
        } catch (\Throwable) {
            return null;
        }
    }
}
