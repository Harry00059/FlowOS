<?php

namespace App\Support;

/**
 * Time-of-day greeting used in the admin top bar (matches dashboard logic).
 */
final class AdminGreeting
{
    public static function period(): string
    {
        $h = (int) now()->format('H');
        if ($h < 12) {
            return 'morning';
        }
        if ($h < 17) {
            return 'afternoon';
        }

        return 'evening';
    }
}
