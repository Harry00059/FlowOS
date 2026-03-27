<?php

namespace App\Support;

/**
 * Single brand image for login hero and app chrome.
 * Prefers login-side-logo.* (legacy login), then logo.* under public/assets/img.
 */
final class BrandLogo
{
    private const CANDIDATES = [
        'login-side-logo.png',
        'login-side-logo.webp',
        'login-side-logo.jpg',
        'login-side-logo.jpeg',
        'logo.png',
        'logo.webp',
        'logo.jpg',
        'logo.jpeg',
    ];

    public static function basename(): ?string
    {
        $dir = public_path('assets/img');
        foreach (self::CANDIDATES as $name) {
            $path = $dir.DIRECTORY_SEPARATOR.$name;
            if (is_file($path)) {
                return $name;
            }
        }

        return null;
    }

    /** Absolute URL; empty string when no file on disk (avoids 404). */
    public static function publicUrl(): string
    {
        $url = self::publicUrlOrNull();

        return $url ?? '';
    }

    /** Same as publicUrl(), or null when no file (e.g. login hero conditional). */
    public static function publicUrlOrNull(): ?string
    {
        $name = self::basename();
        if ($name === null) {
            return null;
        }

        return asset('assets/img/'.$name);
    }
}
