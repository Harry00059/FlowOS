<?php

namespace App\Support;

final class WhatsAppNumber
{
    /**
     * Indian mobile: strip to up to 10 digits (legacy cleanMobile()).
     */
    public static function digits10(?string $number): string
    {
        if ($number === null || $number === '') {
            return '';
        }
        $clean = preg_replace('/\D/', '', $number) ?? '';
        if (strlen($clean) === 12 && str_starts_with($clean, '91')) {
            $clean = substr($clean, 2);
        }
        if (strlen($clean) === 11 && str_starts_with($clean, '0')) {
            $clean = substr($clean, 1);
        }

        return $clean;
    }

    /**
     * Country code + digits (legacy waNumber()).
     */
    public static function withCountryCode91(?string $number): string
    {
        $d = self::digits10($number);

        return strlen($d) === 10 ? '91'.$d : $d;
    }

    /**
     * Digits-only value suitable for https://wa.me/…
     */
    public static function forUrl(?string $mobile): string
    {
        if ($mobile === null || $mobile === '') {
            return '';
        }

        $d = preg_replace('/\D/', '', $mobile) ?? '';
        if (strlen($d) > 10) {
            $d = substr($d, -10);
        }
        if (strlen($d) === 10) {
            return '91'.$d;
        }

        return $d;
    }
}
