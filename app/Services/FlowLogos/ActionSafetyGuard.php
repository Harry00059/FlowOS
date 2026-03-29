<?php

declare(strict_types=1);

namespace App\Services\FlowLogos;

final class ActionSafetyGuard
{
    /**
     * @param array{intent:string|null, unknown_words:list<string>} $parsed
     * @return array{allowed:bool, reasons:list<string>}
     */
    public function check(string $mode, array $parsed): array
    {
        $reasons = [];

        if ($parsed['intent'] === null) {
            $reasons[] = 'intent_not_detected';
        }

        if (count($parsed['unknown_words']) > 4) {
            $reasons[] = 'too_many_unknown_words';
        }

        if (in_array($mode, ['assist', 'auto'], true) && count($parsed['unknown_words']) > 0) {
            $reasons[] = 'unresolved_vocabulary';
        }

        return [
            'allowed' => $reasons === [],
            'reasons' => $reasons,
        ];
    }
}
