<?php

declare(strict_types=1);

namespace App\Services\FlowLogos;

final class ActionabilityFilterService
{
    public function classify(string $message): string
    {
        $text = trim(mb_strtolower($message));
        if ($text === '') {
            return 'ignore';
        }

        $noise = array_map(
            static fn (mixed $v): string => mb_strtolower(trim((string) $v)),
            (array) config('flowlogos.noise_keywords', [])
        );

        if (in_array($text, $noise, true)) {
            return 'ignore';
        }

        if (mb_strlen($text) <= 3) {
            return 'maybe_actionable';
        }

        return 'actionable';
    }
}
