<?php

declare(strict_types=1);

namespace App\Services\Language;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Records unknown phrases after FlowChat / Kairon blocks — structured for safe auto-alias review.
 */
final class LearningService
{
    /**
     * @param  list<string>  $tokens
     * @param  list<string>|null  $fuzzyTokens
     */
    public function logUnknownPhrase(
        string $input,
        array $tokens,
        ?array $fuzzyTokens = null,
        ?string $suggestedAction = null,
        ?float $confidence = null,
        ?string $aliasKey = null,
    ): void {
        if (! Schema::hasTable('flow_unknown_phrases')) {
            return;
        }

        if (! Schema::hasColumn('flow_unknown_phrases', 'fuzzy_tokens')) {
            self::logUnknownPhraseLegacy($input, $tokens);

            return;
        }

        $input = trim($input);
        if ($input === '') {
            return;
        }

        $cleaned = self::cleanedFromTokens($tokens);
        if ($cleaned === '') {
            $cleaned = mb_strtolower(preg_replace('/\s+/u', ' ', $input) ?? $input);
        }

        $cleaned = mb_substr($cleaned, 0, 512);

        if ($fuzzyTokens === null || $fuzzyTokens === []) {
            $fuzzyTokens = array_values(array_map(static fn ($t): string => (string) $t, $tokens));
        } else {
            $fuzzyTokens = array_values(array_map(static fn ($t): string => (string) $t, $fuzzyTokens));
        }

        $suggestedAction = $suggestedAction !== null && trim($suggestedAction) !== ''
            ? mb_substr(trim($suggestedAction), 0, 64)
            : null;

        if ($aliasKey !== null) {
            $aliasKey = mb_substr(mb_strtolower(trim($aliasKey)), 0, 128);
            if ($aliasKey === '') {
                $aliasKey = null;
            }
        }

        if ($confidence !== null) {
            $confidence = round(max(0.0, min(1.0, $confidence)), 3);
        }

        $now = now();

        try {
            $encodedTokens = json_encode(array_values($tokens), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
            $encodedFuzzy = json_encode($fuzzyTokens, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        } catch (\JsonException) {
            return;
        }

        DB::transaction(function () use (
            $input,
            $cleaned,
            $encodedTokens,
            $encodedFuzzy,
            $suggestedAction,
            $confidence,
            $aliasKey,
            $now,
        ): void {
            $row = DB::table('flow_unknown_phrases')->where('cleaned_input', $cleaned)->first();
            if ($row === null) {
                $streak = ($suggestedAction !== null && $confidence !== null && $confidence >= 0.7) ? 1 : 0;

                DB::table('flow_unknown_phrases')->insert([
                    'raw_input' => $input,
                    'cleaned_input' => $cleaned,
                    'tokens' => $encodedTokens,
                    'fuzzy_tokens' => $encodedFuzzy,
                    'suggested_action' => $suggestedAction,
                    'confidence' => $confidence,
                    'alias_key' => $aliasKey,
                    'same_action_streak' => $streak,
                    'count' => 1,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                return;
            }

            $prevSuggested = isset($row->suggested_action) && is_string($row->suggested_action)
                ? $row->suggested_action : null;
            $prevStreak = isset($row->same_action_streak) ? (int) $row->same_action_streak : 0;

            $streak = self::nextStreak(
                $prevSuggested,
                $prevStreak,
                $suggestedAction,
                $confidence,
            );

            DB::table('flow_unknown_phrases')->where('id', (int) $row->id)->update([
                'count' => (int) $row->count + 1,
                'raw_input' => $input,
                'tokens' => $encodedTokens,
                'fuzzy_tokens' => $encodedFuzzy,
                'suggested_action' => $suggestedAction,
                'confidence' => $confidence,
                'alias_key' => $aliasKey ?? ($row->alias_key ?? null),
                'same_action_streak' => $streak,
                'updated_at' => $now,
            ]);
        });
    }

    /**
     * @param  list<string>  $tokens
     */
    private static function cleanedFromTokens(array $tokens): string
    {
        if ($tokens === []) {
            return '';
        }

        return implode(' ', $tokens);
    }

    private static function nextStreak(
        ?string $prevSuggested,
        int $prevStreak,
        ?string $newSuggested,
        ?float $confidence,
    ): int {
        if ($newSuggested === null || $confidence === null || $confidence < 0.7) {
            return 0;
        }

        if ($prevSuggested !== null && strcasecmp($prevSuggested, $newSuggested) === 0) {
            return $prevStreak + 1;
        }

        return 1;
    }

    /**
     * @param  list<string>  $tokens
     */
    private static function logUnknownPhraseLegacy(string $input, array $tokens): void
    {
        $input = trim($input);
        if ($input === '') {
            return;
        }

        $cleaned = self::cleanedFromTokens($tokens);
        if ($cleaned === '') {
            $cleaned = mb_strtolower(preg_replace('/\s+/u', ' ', $input) ?? $input);
        }

        $cleaned = mb_substr($cleaned, 0, 512);

        $now = now();
        try {
            $encoded = json_encode(array_values($tokens), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        } catch (\JsonException) {
            return;
        }

        DB::transaction(function () use ($input, $cleaned, $encoded, $now): void {
            $row = DB::table('flow_unknown_phrases')->where('cleaned_input', $cleaned)->first();
            if ($row === null) {
                DB::table('flow_unknown_phrases')->insert([
                    'raw_input' => $input,
                    'cleaned_input' => $cleaned,
                    'tokens' => $encoded,
                    'count' => 1,
                    'created_at' => $now,
                ]);

                return;
            }

            DB::table('flow_unknown_phrases')->where('id', (int) $row->id)->update([
                'count' => (int) $row->count + 1,
                'raw_input' => $input,
                'tokens' => $encoded,
            ]);
        });
    }
}
