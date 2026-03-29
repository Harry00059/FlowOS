<?php

declare(strict_types=1);

namespace App\Services\FlowLogos;

final class FlowLogosService
{
    /**
     * @return array{intent:string|null, score:int, unknown_words:list<string>}
     */
    public function parse(string $message): array
    {
        $normalized = mb_strtolower(trim($message));
        $intentKeywords = (array) config('flowlogos.intent_keywords', []);

        $bestIntent = null;
        $bestScore = 0;

        foreach ($intentKeywords as $intent => $phrases) {
            foreach ((array) $phrases as $phrase) {
                $phraseNorm = mb_strtolower(trim((string) $phrase));
                if ($phraseNorm === '') {
                    continue;
                }
                if (str_contains($normalized, $phraseNorm)) {
                    $score = min(100, max(35, mb_strlen($phraseNorm) * 4));
                    if ($score > $bestScore) {
                        $bestScore = $score;
                        $bestIntent = (string) $intent;
                    }
                }
            }
        }

        $words = preg_split('/\s+/u', preg_replace('/[^\p{L}\p{N}\s\-]/u', ' ', $normalized) ?? '') ?: [];
        $knownWords = [];
        foreach ($intentKeywords as $phrases) {
            foreach ((array) $phrases as $phrase) {
                $knownWords = array_merge($knownWords, preg_split('/\s+/u', mb_strtolower((string) $phrase)) ?: []);
            }
        }
        $knownWords = array_values(array_unique(array_filter($knownWords, static fn (string $w): bool => $w !== '')));

        $unknownWords = [];
        foreach ($words as $word) {
            $w = trim((string) $word);
            if ($w === '' || mb_strlen($w) < 3) {
                continue;
            }
            if (! in_array($w, $knownWords, true)) {
                $unknownWords[] = $w;
            }
        }

        return [
            'intent' => $bestIntent,
            'score' => $bestScore,
            'unknown_words' => array_values(array_unique($unknownWords)),
        ];
    }
}
