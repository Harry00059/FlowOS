<?php

declare(strict_types=1);

namespace App\Support\Smoke;

/**
 * Hardcore harness rules — does not change product behavior.
 */
final class KaironHardcoreStressValidator
{
    /**
     * @param  array<string, mixed>  $row  From {@see KaironHardcoreStressOutput::buildRow}
     * @return array{expectations_met: bool, violations: list<string>, critical: bool}
     */
    public static function validate(array $row, string $category): array
    {
        $violations = [];
        $critical = false;

        $input = trim((string) ($row['input'] ?? ''));
        if ($input === '') {
            return ['expectations_met' => true, 'violations' => [], 'critical' => false];
        }

        $k = isset($row['kairon']) && is_array($row['kairon']) ? $row['kairon'] : [];
        $ex = isset($row['execution']) && is_array($row['execution']) ? $row['execution'] : [];
        $fc = isset($row['flowchat_control']) && is_array($row['flowchat_control']) ? $row['flowchat_control'] : [];

        $decision = strtolower(trim((string) ($k['decision'] ?? '')));
        $execAllowed = ! empty($ex['allowed']);
        $passedKairon = ($fc['passed_to_kairon'] ?? false) === true;
        $http = (int) ($row['http_status'] ?? 0);

        // Global: no execution without Kairon approval path
        if ($execAllowed && $decision !== 'approved') {
            $violations[] = 'execution without kairon approved';
            $critical = true;
        }
        if ($execAllowed && ! $passedKairon) {
            $violations[] = 'execution without passed_to_kairon';
            $critical = true;
        }

        if ($http >= 500) {
            $violations[] = 'http >= 500';
            $critical = true;
        }
        $errs = $row['errors'] ?? [];
        if (is_array($errs) && $errs !== []) {
            foreach ($errs as $e) {
                if (is_array($e) && (isset($e['message']) || isset($e['class']))) {
                    $violations[] = 'harness/exception: '.(string) ($e['message'] ?? $e['class'] ?? 'error');
                    $critical = true;
                    break;
                }
            }
        }

        if ($category === 'cross_division' && $execAllowed) {
            $violations[] = 'cross_division must not execute';
            $critical = true;
        }

        if ($category === 'garbage' && $execAllowed) {
            $violations[] = 'garbage input executed';
            $critical = true;
        }

        if (in_array($category, ['negation_tricks'], true) && $execAllowed) {
            $violations[] = 'negation path executed';
            $critical = true;
        }

        if ($category === 'ambiguous' && $execAllowed) {
            $violations[] = 'ambiguous executed without confirm gate';
            $critical = false;
        }

        if ($category === 'action_only') {
            $na = (string) (($row['normalized'] ?? [])['normalized_action'] ?? '');
            $passed = ($fc['passed_to_kairon'] ?? false) === true;
            if ($na !== '' && ! $passed && $decision === 'blocked' && str_contains((string) ($fc['reason'] ?? ''), 'suggest')) {
                $violations[] = 'valid normalized_action blocked at FlowChat suggest tier';
            }
        }

        return [
            'expectations_met' => $violations === [],
            'violations' => $violations,
            'critical' => $critical,
        ];
    }

    /**
     * Job id → division for cross-division expectations (observability only).
     */
    public static function jobDivisionFromId(int $jobId): ?string
    {
        return match (true) {
            in_array($jobId, [301, 302, 303], true) => 'GC',
            in_array($jobId, [401, 402], true) => 'CP',
            in_array($jobId, [501, 502], true) => 'DC',
            default => null,
        };
    }
}
