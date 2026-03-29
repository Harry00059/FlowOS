<?php

declare(strict_types=1);

namespace App\Services\FlowLogos;

final class ConfidenceEngine
{
    /**
     * @param array{intent:string|null, score:int, unknown_words:list<string>} $parsed
     */
    public function score(string $actionability, array $parsed): int
    {
        if ($actionability === 'ignore') {
            return 0;
        }

        $intentSignal = $parsed['intent'] !== null ? 35 : 0;
        $parserSignal = max(0, min(35, (int) round(((int) $parsed['score']) * 0.35)));
        $unknownPenalty = min(20, count($parsed['unknown_words']) * 5);

        $base = $intentSignal + $parserSignal + 30;
        $score = max(0, min(100, $base - $unknownPenalty));

        if ($actionability === 'maybe_actionable') {
            $score = max(0, $score - 15);
        }

        return $score;
    }
}
