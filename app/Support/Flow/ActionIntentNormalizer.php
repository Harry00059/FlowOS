<?php

declare(strict_types=1);

namespace App\Support\Flow;

use App\Services\Language\FuzzyNormalizer;

/**
 * Domain action labels for observability / future routing (does not change execution by itself).
 */
final class ActionIntentNormalizer
{
    private const SIMILARITY_MIN = 80.0;

    private const LEVENSHTEIN_MAX = 2;

    /**
     * @param  list<string>  $fuzzyTokens  from {@see FuzzyNormalizer::normalizeSentence}
     * @return array{action: string, confidence: float}|null
     */
    public static function detect(string $message, array $fuzzyTokens): ?array
    {
        $message = trim($message);
        if ($message === '') {
            return null;
        }

        $aliasHit = self::matchLearnedAlias($message, $fuzzyTokens);
        if ($aliasHit !== null) {
            return $aliasHit;
        }

        $lower = mb_strtolower($message);
        $faulty = array_map('strval', (array) config('flowlogos_actions.faulty_keywords', []));
        /** @var array<string, list<string>> $actions */
        $actions = (array) config('flowlogos_actions.actions', []);

        $hasPrint = str_contains($lower, 'print')
            || self::tokensContain($fuzzyTokens, 'print')
            || self::tokensContainFuzzy($fuzzyTokens, ['print', 'printing', 'printed']);

        $hasFaulty = self::messageHintsFaulty($lower, $fuzzyTokens, $faulty);

        if ($hasPrint && $hasFaulty) {
            return ['action' => 'FAULTY_PRINT', 'confidence' => 0.92];
        }

        $bestAction = null;
        $bestScore = 0.0;

        foreach ($actions as $action => $synonyms) {
            if ($action === 'FAULTY_PRINT') {
                continue;
            }
            if (! is_string($action) || ! is_array($synonyms)) {
                continue;
            }
            $score = self::bestSynonymScore($fuzzyTokens, $lower, $synonyms);
            if ($score > $bestScore) {
                $bestScore = $score;
                $bestAction = $action;
            }
        }

        if ($bestAction === null || $bestScore < 0.55) {
            return null;
        }

        return ['action' => $bestAction, 'confidence' => round(min(1.0, $bestScore), 2)];
    }

    /**
     * Safe reviewable aliases from config/flow_action_aliases.php (manual or auto_learned).
     *
     * @param  list<string>  $fuzzyTokens
     * @return array{action: string, confidence: float}|null
     */
    private static function matchLearnedAlias(string $message, array $fuzzyTokens): ?array
    {
        $aliases = config('flow_action_aliases', []);
        if (! is_array($aliases) || $aliases === []) {
            return null;
        }

        $lower = mb_strtolower($message);

        foreach ($aliases as $key => $meta) {
            $keyNorm = mb_strtolower(trim((string) $key));
            if ($keyNorm === '') {
                continue;
            }
            $canonical = self::aliasMetaToCanonical($meta);
            if ($canonical === null || $canonical === '') {
                continue;
            }

            $quoted = preg_quote($keyNorm, '/');
            if (preg_match('/\b'.$quoted.'\b/u', $lower) === 1) {
                return ['action' => $canonical, 'confidence' => 0.78];
            }

            $keyTok = FuzzyNormalizer::normalizeWord($keyNorm);
            if ($keyTok !== '' && self::tokenMatchesAny($keyTok, $fuzzyTokens)) {
                return ['action' => $canonical, 'confidence' => 0.78];
            }
        }

        return null;
    }

    private static function aliasMetaToCanonical(mixed $meta): ?string
    {
        if (is_string($meta)) {
            $t = trim($meta);

            return $t !== '' ? $t : null;
        }
        if (! is_array($meta)) {
            return null;
        }
        if (isset($meta['canonical']) && is_string($meta['canonical'])) {
            $t = trim($meta['canonical']);

            return $t !== '' ? $t : null;
        }
        if (isset($meta['to']) && is_string($meta['to'])) {
            $t = trim($meta['to']);

            return $t !== '' ? $t : null;
        }

        return null;
    }

    /**
     * @param  list<string>  $fuzzyTokens
     * @param  list<string>  $faulty
     */
    private static function messageHintsFaulty(string $lower, array $fuzzyTokens, array $faulty): bool
    {
        foreach ($faulty as $kw) {
            if ($kw === '') {
                continue;
            }
            if (str_contains($lower, mb_strtolower($kw))) {
                return true;
            }
            $kwNorm = FuzzyNormalizer::normalizeWord($kw);
            if ($kwNorm !== '' && self::tokenMatchesAny($kwNorm, $fuzzyTokens)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<string>  $tokens
     */
    private static function tokensContain(array $tokens, string $needle): bool
    {
        foreach ($tokens as $t) {
            if ($t === $needle) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<string>  $tokens
     * @param  list<string>  $candidates
     */
    private static function tokensContainFuzzy(array $tokens, array $candidates): bool
    {
        foreach ($candidates as $c) {
            if (self::tokenMatchesAny(FuzzyNormalizer::normalizeWord($c), $tokens)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<string>  $fuzzyTokens
     * @param  list<string|int|float>  $synonyms
     */
    private static function bestSynonymScore(array $fuzzyTokens, string $lower, array $synonyms): float
    {
        $best = 0.0;
        foreach ($synonyms as $syn) {
            if (! is_string($syn) || trim($syn) === '') {
                continue;
            }
            $synLower = mb_strtolower($syn);
            if (str_contains($lower, $synLower)) {
                $best = max($best, 0.9);
            }
            $parts = FuzzyNormalizer::normalizeSentence($syn);
            if ($parts === []) {
                continue;
            }
            if (count($parts) === 1) {
                if (self::tokenMatchesAny($parts[0], $fuzzyTokens)) {
                    $best = max($best, 0.88);
                } elseif (self::fuzzyTokenScore($parts[0], $fuzzyTokens) > 0) {
                    $best = max($best, self::fuzzyTokenScore($parts[0], $fuzzyTokens));
                }

                continue;
            }
            $joinedPhrase = implode('', $parts);
            $joinedFlow = implode('', $fuzzyTokens);
            $pctPhrase = 0.0;
            if ($joinedFlow !== '' && str_contains($joinedFlow, $joinedPhrase)) {
                $best = max($best, 0.85);
            } elseif ($joinedFlow !== '') {
                similar_text($joinedFlow, $joinedPhrase, $pctPhrase);
                if ($pctPhrase >= 80.0) {
                    $best = max($best, 0.85);
                }
            }
        }

        return $best;
    }

    /**
     * @param  list<string>  $haystack
     */
    private static function fuzzyTokenScore(string $needle, array $haystack): float
    {
        $best = 0.0;
        foreach ($haystack as $t) {
            if (self::stringsMatch($needle, $t)) {
                return 0.82;
            }
            $pct = 0.0;
            similar_text($needle, $t, $pct);
            if ($pct >= self::SIMILARITY_MIN) {
                $best = max($best, $pct / 100);
            }
        }

        return $best;
    }

    /**
     * @param  list<string>  $tokens
     */
    private static function tokenMatchesAny(string $needle, array $tokens): bool
    {
        foreach ($tokens as $t) {
            if (self::stringsMatch($needle, $t)) {
                return true;
            }
        }

        return false;
    }

    private static function stringsMatch(string $a, string $b): bool
    {
        if ($a === $b) {
            return true;
        }
        if (strlen($a) > 255 || strlen($b) > 255) {
            $pct = 0.0;
            similar_text($a, $b, $pct);

            return $pct >= self::SIMILARITY_MIN;
        }

        if (levenshtein($a, $b) <= self::LEVENSHTEIN_MAX) {
            return true;
        }
        $pct = 0.0;
        similar_text($a, $b, $pct);

        return $pct >= self::SIMILARITY_MIN;
    }
}
