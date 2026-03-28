<?php

declare(strict_types=1);

namespace App\Support;

final class SmartNotePresentation
{
    public static function typeEmoji(string $noteType): string
    {
        return match ($noteType) {
            'customer' => '👤',
            'parts' => '🔧',
            'followup' => '🔔',
            'payment' => '💰',
            'access' => '🚪',
            default => '📝',
        };
    }
}
