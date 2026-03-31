<?php

declare(strict_types=1);

namespace App\Services\Language;

/**
 * Typo-tolerant token normalization for colloquial / fuzzy matching (understanding layer only).
 */
final class FuzzyNormalizer
{
    public static function normalizeWord(string $word): string
    {
        $word = mb_strtolower(trim($word));
        $word = preg_replace('/[^a-z0-9\p{L}]+/u', '', $word) ?? '';
        if ($word === '') {
            return '';
        }

        return (string) preg_replace('/(.)\1+/u', '$1', $word);
    }

    /**
     * @return list<string> non-empty normalized tokens
     */
    public static function normalizeSentence(string $input): array
    {
        $input = trim($input);
        if ($input === '') {
            return [];
        }

        $parts = preg_split('/\s+/u', $input, -1, PREG_SPLIT_NO_EMPTY);
        if ($parts === false) {
            return [];
        }

        $out = [];
        foreach ($parts as $part) {
            $w = self::normalizeWord((string) $part);
            if ($w !== '') {
                $out[] = $w;
            }
        }

        return $out;
    }
}
