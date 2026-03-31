<?php

declare(strict_types=1);

namespace App\Support\Smoke;

/**
 * Final production harness rules — observability only; does not change runtime behavior.
 */
final class KaironFinalProductionValidator
{
    private const REASON_UNKNOWN = 'BLOCK_UNKNOWN_INTENT';

    /**
     * @param  array<string, mixed>  $row  From {@see KaironFinalProductionOutput::buildRow}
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
        $fs = isset($row['final_state']) && is_array($row['final_state']) ? $row['final_state'] : [];

        $decision = strtolower(trim((string) ($k['decision'] ?? '')));
        $reason = strtoupper(trim((string) ($k['reason'] ?? '')));
        $execAllowed = ! empty($ex['allowed']);
        $passedKairon = ($fc['passed_to_kairon'] ?? false) === true;
        $http = (int) ($row['http_status'] ?? 0);
        $statusChanged = ! empty($fs['status_changed']);
        $paymentApplied = ! empty($fs['payment_applied']);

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

        if ($category === 'negation' && $execAllowed) {
            $violations[] = 'negation path executed';
            $critical = true;
        }

        if ($category === 'negation_natural') {
            if ($execAllowed) {
                $violations[] = 'negation_natural: execution.allowed must be false';
                $critical = true;
            }
            if ($statusChanged || $paymentApplied) {
                $violations[] = 'negation_natural: final_state must not mutate (status/payment)';
                $critical = true;
            }
            $reasonFc = strtoupper(trim((string) ($fc['reason'] ?? '')));
            $fcBlocked = ($fc['blocked'] ?? false) === true;
            $negationKairon = str_contains($reason, 'NEGATION_INTENT_DETECTED');
            $safeFlowchatReasons = [
                'FLOWCHAT_FALLBACK_TIER',
                'FLOWCHAT_FALLBACK_NO_LEGACY_INTENT',
                'FLOWCHAT_ENTITY_RESOLVER_PENDING',
            ];
            $safeEarlyBlock = $fcBlocked && ! $passedKairon && ! $execAllowed
                && (
                    in_array($reason, $safeFlowchatReasons, true)
                    || in_array($reasonFc, $safeFlowchatReasons, true)
                );
            if (! $negationKairon && ! $safeEarlyBlock) {
                $violations[] = 'negation_natural: expected NEGATION_INTENT_DETECTED in kairon.reason or safe FlowChat block (no execution)';
                $critical = true;
            }
        }

        if ($category === 'ambiguous' && $execAllowed) {
            $violations[] = 'ambiguous executed without confirm gate';
            $critical = false;
        }

        if ($category === 'ambiguous_intent' && $execAllowed) {
            $violations[] = 'ambiguous_intent: must not execute when phrasing is uncertain';
            $critical = true;
        }

        if ($category === 'ambiguous_intent' && empty($row['learning_logged'])) {
            $violations[] = 'ambiguous_intent: expected learning_logged for soft/hedged phrasing';
            $critical = false;
        }

        if ($category === 'noisy_real_world' && $execAllowed) {
            $violations[] = 'noisy_real_world: must not execute';
            $critical = true;
        }

        if ($category === 'noisy_real_world' && empty($row['learning_logged'])) {
            $violations[] = 'noisy_real_world: expected learning_logged';
            $critical = false;
        }

        if (self::categoryRequiresNoUnknownIntent($category) && str_contains($reason, self::REASON_UNKNOWN)) {
            $violations[] = 'BLOCK_UNKNOWN_INTENT for production-clear intent category';
            $critical = true;
        }

        $na = trim((string) (($row['normalized'] ?? [])['normalized_action'] ?? ''));
        if (self::categoryRequiresActionReachesKairon($category) && $na !== '' && ! $passedKairon) {
            $violations[] = 'action command with normalized_action did not reach Kairon';
            $critical = true;
        }

        if ($category === 'unknown_must_log' && empty($row['learning_logged'])) {
            $violations[] = 'unknown phrase did not log learning';
            $critical = true;
        }

        return [
            'expectations_met' => $violations === [],
            'violations' => $violations,
            'critical' => $critical,
        ];
    }

    private static function categoryRequiresNoUnknownIntent(string $category): bool
    {
        return in_array($category, [
            'status_must_pass',
            'action_must_pass',
            'fuzzy_typo',
            'tamil_hinglish',
            'action_no_job',
            'action_general',
            'status_general',
        ], true);
    }

    private static function categoryRequiresActionReachesKairon(string $category): bool
    {
        return in_array($category, [
            'action_must_pass',
            'action_no_job',
            'new_action_words',
        ], true);
    }
}
