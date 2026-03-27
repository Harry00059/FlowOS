<?php

namespace App\Support;

/**
 * Centralized validation helpers (legacy config/validators.php).
 */
final class SstValidators
{
    /**
     * Validate and normalize Indian mobile to 10 digits.
     * Returns normalized string or empty string if invalid.
     */
    public static function mobile(?string $value): string
    {
        $clean = WhatsAppNumber::digits10(trim((string) ($value ?? '')));

        return strlen($clean) === 10 ? $clean : '';
    }

    /**
     * Validate email. Returns trimmed email or empty string if invalid.
     */
    public static function email(?string $value): string
    {
        $email = trim((string) ($value ?? ''));
        if ($email === '') {
            return '';
        }

        return filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : '';
    }

    /**
     * Validate date format. Returns the string or false if invalid.
     *
     * @param  string  $format  e.g. Y-m-d, Y-m
     */
    public static function date(?string $value, string $format = 'Y-m-d'): string|false
    {
        $val = trim((string) ($value ?? ''));
        if ($val === '') {
            return false;
        }
        $d = \DateTime::createFromFormat($format, $val);

        return $d && $d->format($format) === $val ? $val : false;
    }
}
