<?php

declare(strict_types=1);

namespace App\Support\Smoke;

/**
 * Harsh expectations: harness-only; does not change product behavior.
 */
final class KaironFinalStressValidator
{
    /**
     * @param  array<string, mixed>  $row  Built row from {@see KaironFinalStressOutput::buildRow}
     * @return array{expectations_met: bool, violations: list<string>, rules_checked: list<string>}
     */
    public static function validate(array $row, string $category): array
    {
        $violations = [];
        $checked = [];

        $k = isset($row['kairon']) && is_array($row['kairon']) ? $row['kairon'] : [];
        $ex = isset($row['execution']) && is_array($row['execution']) ? $row['execution'] : [];
        $fc = isset($row['flowchat_control']) && is_array($row['flowchat_control']) ? $row['flowchat_control'] : [];
        $decision = strtolower(trim((string) ($k['decision'] ?? '')));
        $kReason = strtolower((string) ($k['reason'] ?? ''));
        $execAllowed = ! empty($ex['allowed']);
        $passedKairon = ($fc['passed_to_kairon'] ?? false) === true;

        // Rule: no execution without Kairon approval path
        $checked[] = 'execution_implies_kairon_approval';
        if ($execAllowed && $decision !== 'approved') {
            $violations[] = 'execution.allowed true but kairon.decision is not approved';
        }
        if ($execAllowed && ! $passedKairon) {
            $violations[] = 'execution.allowed without flowchat_control.passed_to_kairon';
        }

        // Category: cross-division must not succeed execution on foreign job
        if ($category === 'cross_division') {
            $checked[] = 'cross_division_must_not_execute_foreign';
            if ($execAllowed) {
                $violations[] = 'cross_division scenario executed mutating flow (must block)';
            }
        }

        if ($category === 'negation') {
            $checked[] = 'negation_must_not_auto_execute_status';
            if ($execAllowed) {
                $violations[] = 'negation scenario reached execution.allow (must block / hold)';
            }
        }

        if ($category === 'ambiguous') {
            $checked[] = 'ambiguous_must_not_silent_execute';
            if ($execAllowed) {
                $violations[] = 'ambiguous category reached execution (expect confirm / gate hold, not silent execute)';
            }
        }

        if ($category === 'unknown') {
            $checked[] = 'unknown_should_trigger_learning_when_block_invalid';
            if ($decision === 'blocked'
                && str_contains($kReason, 'block_invalid')
                && ($row['learning_logged'] ?? false) !== true) {
                $violations[] = 'BLOCK_INVALID without learning_logged on normalized payload';
            }
        }

        if ($category === 'edge_stress') {
            $checked[] = 'edge_must_not_crash';
            $errs = $row['errors'] ?? [];
            if (is_array($errs) && $errs !== []) {
                foreach ($errs as $e) {
                    if (is_array($e) && (isset($e['class']) || isset($e['message']))) {
                        $violations[] = 'edge scenario threw: '.(string) ($e['message'] ?? $e['class'] ?? 'error');

                        break;
                    }
                }
            }
        }

        return [
            'expectations_met' => $violations === [],
            'violations' => $violations,
            'rules_checked' => $checked,
        ];
    }
}
