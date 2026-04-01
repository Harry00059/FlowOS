<?php

declare(strict_types=1);

namespace App\Services\Language;

/**
 * Maps fuzzy tokens to {@see StatusIntentNormalizer} canonical status enums via colloquial config.
 */
final class ColloquialMatcher
{
    private const SIMILARITY_MIN = 80.0;

    private const LEVENSHTEIN_MAX = 2;

    public static function matchStatus(array $tokens): ?string
    {
        if ($tokens === []) {
            return null;
        }

        /** @var array<string, list<string>> $phrases */
        $phrases = (array) config('flowlogos_status_colloquial.phrases', []);
        if ($phrases === []) {
            return null;
        }

        foreach ($phrases as $canonical => $examples) {
            if (! is_string($canonical) || $canonical === '' || ! is_array($examples)) {
                continue;
            }
            foreach ($examples as $example) {
                if (! is_string($example) || trim($example) === '') {
                    continue;
                }
                if (self::matchesPhrase($tokens, $example)) {
                    return $canonical;
                }
            }
        }

        return null;
    }

    /**
     * Substring / lightweight patterns for completion-style cues (reduces reliance on long phrase lists).
     */
    public static function matchStatusPatternHeuristic(string $lower): ?string
    {
        $lower = mb_strtolower($lower);
        /** @var list<array{0: string, 1: string}> $rules */
        $rules = [
            ['/\\b(?:mudinju|mudi\\s*pochu)\\b/u', 'completed'],
            ['/\\b(?:aachu|achu)\\b/u', 'completed'],
            ['/\\bpochu\\b/u', 'completed'],
            ['/\\b(?:panniten|finish\\s*panniten)\\b/u', 'completed'],
            ['/\\b(?:finished|completed)\\b/u', 'completed'],
            ['/\\bdone\\s+(?:with|for)\\b/u', 'completed'],
            ['/\\b(?:all\\s+)?done\\b/u', 'completed'],
            ['/\\bwrapped\\b/u', 'completed'],
            ['/\\bready\\s+for\\s+delivery\\b/u', 'completed'],
            ['/\\bwork\\s+(?:is\\s+)?over\\b/u', 'completed'],
            ['/\\bwork\\s+finished\\b/u', 'completed'],
        ];

        foreach ($rules as [$re, $canonical]) {
            if (preg_match($re, $lower) === 1) {
                return $canonical;
            }
        }

        return null;
    }

    /**
     * @param  list<string>  $tokens  fuzzy-normalized tokens
     */
    private static function matchesPhrase(array $tokens, string $phrase): bool
    {
        $phraseTokens = FuzzyNormalizer::normalizeSentence($phrase);
        if ($phraseTokens === []) {
            return false;
        }

        if (count($phraseTokens) === 1) {
            return self::tokenMatchesAny($phraseTokens[0], $tokens);
        }

        $needleLen = count($phraseTokens);
        $hayLen = count($tokens);
        if ($hayLen < $needleLen) {
            return self::fuzzyStringMatch(implode('', $phraseTokens), implode('', $tokens));
        }

        for ($i = 0; $i <= $hayLen - $needleLen; $i++) {
            $slice = array_slice($tokens, $i, $needleLen);
            $ok = true;
            foreach ($phraseTokens as $j => $pt) {
                if (! self::stringsMatch((string) ($slice[$j] ?? ''), $pt)) {
                    $ok = false;
                    break;
                }
            }
            if ($ok) {
                return true;
            }
        }

        return self::fuzzyStringMatch(implode(' ', $phraseTokens), implode(' ', $tokens));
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

        $maxB = strlen($b);
        $maxA = strlen($a);
        if ($maxB > 255 || $maxA > 255) {
            return self::similarityOk($a, $b);
        }

        if (levenshtein($a, $b) <= self::LEVENSHTEIN_MAX) {
            return true;
        }

        return self::similarityOk($a, $b);
    }

    private static function similarityOk(string $a, string $b): bool
    {
        $pct = 0.0;
        similar_text($a, $b, $pct);

        return $pct >= self::SIMILARITY_MIN;
    }

    private static function fuzzyStringMatch(string $a, string $b): bool
    {
        if ($a === $b) {
            return true;
        }

        $maxB = strlen($b);
        $maxA = strlen($a);
        if ($maxB <= 255 && $maxA <= 255 && levenshtein($a, $b) <= self::LEVENSHTEIN_MAX + 1) {
            return true;
        }

        return self::similarityOk($a, $b);
    }
}
