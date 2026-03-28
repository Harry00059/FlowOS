<?php

declare(strict_types=1);

namespace App\Support;

/**
 * JSON round-trip for Inertia: converts objects/Carbon/MessageBag to plain arrays.
 *
 * @phpstan-type Encoded array<string, mixed>
 */
final class InertiaProps
{
    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function encode(array $data): array
    {
        return json_decode(json_encode($data, JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR);
    }
}
