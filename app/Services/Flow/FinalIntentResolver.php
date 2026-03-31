<?php

declare(strict_types=1);

namespace App\Services\Flow;

/**
 * Final pass on the integration contract: reconcile UNKNOWN with normalized_action / normalized_status.
 *
 * @param  array<string, mixed>  $normalized
 * @return array<string, mixed>
 */
final class FinalIntentResolver
{
    public const INTENT_ACTION_EXECUTE = 'action_execute';

    public const INTENT_UPDATE_STATUS = 'update_status';

    /**
     * @param  array<string, mixed>  $normalized
     * @return array<string, mixed>
     */
    public static function resolve(array $normalized): array
    {
        if (self::fuzzyTokensAreNoiseOnly($normalized)) {
            $out = $normalized;
            $out['intent'] = 'unknown';
            $out['intent_resolved'] = false;
            $out['normalized_action'] = null;
            unset($out['action_confidence']);

            return $out;
        }

        $intent = strtolower(trim((string) ($normalized['intent'] ?? '')));
        $hasAction = self::nonEmptyString($normalized['normalized_action'] ?? null);
        $hasNormStatus = self::nonEmptyString($normalized['normalized_status'] ?? null);
        $hasStatus = self::nonEmptyString($normalized['status'] ?? null);
        $hasStatusSignal = $hasNormStatus || $hasStatus;

        $out = $normalized;
        $changed = false;

        if ($hasAction && $hasStatusSignal) {
            $out['intent'] = self::INTENT_UPDATE_STATUS;
            $changed = true;
        } elseif ($intent === 'unknown') {
            if ($hasAction) {
                $out['intent'] = self::INTENT_ACTION_EXECUTE;
                $changed = true;
            } elseif ($hasStatusSignal) {
                $out['intent'] = self::INTENT_UPDATE_STATUS;
                $changed = true;
            }
        }

        $finalIntent = strtolower(trim((string) ($out['intent'] ?? '')));
        $out['intent_resolved'] = $finalIntent !== 'unknown';

        return $out;
    }

    private static function nonEmptyString(mixed $v): bool
    {
        return is_string($v) && trim($v) !== '';
    }

    /**
     * Stops parser hallucinations (e.g. "nan nan" → SCAN) from becoming executable actions.
     *
     * @param  array<string, mixed>  $normalized
     */
    private static function fuzzyTokensAreNoiseOnly(array $normalized): bool
    {
        $fuzzy = $normalized['fuzzy_tokens'] ?? null;
        if (! is_array($fuzzy) || $fuzzy === []) {
            return false;
        }
        $tokens = [];
        foreach ($fuzzy as $t) {
            $s = strtolower(trim((string) $t));
            if ($s !== '') {
                $tokens[] = $s;
            }
        }
        if ($tokens === []) {
            return false;
        }

        static $noise = [
            'nan', 'null', 'na', 'n/a', 'none', 'blah', 'foo', 'bar',
            'asdf', 'qwerty', 'zzz', 'hm', 'hmm', 'uh', 'um', 'xxx',
        ];

        foreach ($tokens as $t) {
            if (! in_array($t, $noise, true)) {
                return false;
            }
        }

        return true;
    }
}
