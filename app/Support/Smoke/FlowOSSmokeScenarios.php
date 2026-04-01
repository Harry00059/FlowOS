<?php

declare(strict_types=1);

namespace App\Support\Smoke;

/**
 * Structured catalog for {@see FlowOSSmokeTest}.
 *
 * @phpstan-type Scenario array{
 *     name: string,
 *     user_role: 'admin'|'employee'|'accountant',
 *     input: string,
 *     expected_type: 'success'|'blocked'|'error'|'any',
 *     category?: string,
 *     repeat?: int,
 *     notes?: string
 * }
 */
final class FlowOSSmokeScenarios
{
    /**
     * Placeholders: {job_id}, {mobile}, {customer_tag}
     *
     * @return list<Scenario>
     */
    public static function definitions(): array
    {
        return [
            [
                'name' => 'aegis_illegal_status_jump_blocked',
                'user_role' => 'employee',
                'input' => 'Mark job {job_id} as In Progress',
                'expected_type' => 'blocked',
                'category' => 'aegis',
                'notes' => 'Run while bootstrap job is still Pending: multi-hop status jump is rejected (Kairon gate + Aegis trace).',
            ],
            [
                'name' => 'normal_create_job',
                'user_role' => 'employee',
                'input' => 'Create job for {bootstrap_customer_name} screen replacement service',
                'expected_type' => 'success',
                'category' => 'normal',
            ],
            [
                'name' => 'normal_update_status',
                'user_role' => 'employee',
                'input' => 'Mark job {job_id} as Diagnosing',
                'expected_type' => 'success',
                'category' => 'normal',
            ],
            [
                'name' => 'normal_query_job',
                'user_role' => 'employee',
                'input' => 'show orders',
                'expected_type' => 'success',
                'category' => 'normal',
            ],

            [
                'name' => 'role_admin_mutating_blocked',
                'user_role' => 'admin',
                'input' => 'Add customer SmokeAdminBlock {mobile_admin}',
                'expected_type' => 'blocked',
                'category' => 'role',
            ],
            [
                'name' => 'role_accountant_non_finance_blocked',
                'user_role' => 'accountant',
                'input' => 'show orders',
                'expected_type' => 'blocked',
                'category' => 'role',
            ],
            [
                'name' => 'role_employee_full_flow',
                'user_role' => 'employee',
                'input' => 'Add customer SmokeEmpFlow {mobile_employee}',
                'expected_type' => 'success',
                'category' => 'role',
            ],

            [
                'name' => 'kairon_invalid_job_id_blocked',
                'user_role' => 'employee',
                'input' => 'Mark job 999999999 as Diagnosing',
                'expected_type' => 'blocked',
                'category' => 'kairon',
            ],
            [
                'name' => 'kairon_missing_fields',
                'user_role' => 'employee',
                'input' => 'Create job without customer',
                'expected_type' => 'any',
                'category' => 'kairon',
                'notes' => 'Ambiguous phrase: may be fallback, error, or confirm — only checks the stack survives.',
            ],

            [
                'name' => 'lyra_failure_pulse_1',
                'user_role' => 'employee',
                'input' => 'Mark job 999999991 as Diagnosing',
                'expected_type' => 'blocked',
                'category' => 'lyra',
            ],
            [
                'name' => 'lyra_failure_pulse_2',
                'user_role' => 'employee',
                'input' => 'Mark job 999999992 as Diagnosing',
                'expected_type' => 'blocked',
                'category' => 'lyra',
            ],
            [
                'name' => 'lyra_failure_pulse_3',
                'user_role' => 'employee',
                'input' => 'Mark job 999999993 as Diagnosing',
                'expected_type' => 'blocked',
                'category' => 'lyra',
            ],
            [
                'name' => 'lyra_failure_pulse_4',
                'user_role' => 'employee',
                'input' => 'Mark job 999999994 as Diagnosing',
                'expected_type' => 'blocked',
                'category' => 'lyra',
            ],
            [
                'name' => 'lyra_failure_pulse_5',
                'user_role' => 'employee',
                'input' => 'Mark job 999999995 as Diagnosing',
                'expected_type' => 'blocked',
                'category' => 'lyra',
            ],
            [
                'name' => 'lyra_query_after_failures',
                'user_role' => 'employee',
                'input' => 'list invoices',
                'expected_type' => 'success',
                'category' => 'lyra',
                'notes' => 'Read path; keeps Lyra session warm before overview build.',
            ],

            [
                'name' => 'anomaly_failure_burst',
                'user_role' => 'employee',
                'input' => 'Mark job 999888877 as Diagnosing',
                'expected_type' => 'blocked',
                'category' => 'anomaly',
                'repeat' => 18,
            ],

            [
                'name' => 'edge_empty_input',
                'user_role' => 'employee',
                'input' => '',
                'expected_type' => 'error',
                'category' => 'edge',
            ],
            [
                'name' => 'edge_unknown_intent',
                'user_role' => 'employee',
                'input' => 'flibbergibbet quantum vortex nonsense token zzyyalien',
                'expected_type' => 'success',
                'category' => 'edge',
                'notes' => 'Non-error FlowChat outcomes (e.g. fallback) are acceptable.',
            ],
            [
                'name' => 'edge_rapid_repeat',
                'user_role' => 'employee',
                'input' => 'show orders',
                'expected_type' => 'success',
                'category' => 'edge',
                'repeat' => 4,
            ],
            [
                'name' => 'edge_large_payload',
                'user_role' => 'employee',
                'input' => '',
                'expected_type' => 'any',
                'category' => 'edge',
                'notes' => 'Filled at runtime with a long message.',
            ],
        ];
    }

    /**
     * @return list<string>
     */
    public static function stressMessagePool(): array
    {
        return [
            'show orders',
            'list invoices',
            'Mark job 999999777 as Diagnosing',
            'Add customer StressPoolA 9876500101',
            'flibbergibbet stress fuzz 001',
            'Create job without customer',
            'Mark job 999999888 as In Progress',
        ];
    }

    /**
     * @return list<'admin'|'employee'|'accountant'>
     */
    public static function stressRoles(): array
    {
        return ['admin', 'employee', 'accountant'];
    }
}
