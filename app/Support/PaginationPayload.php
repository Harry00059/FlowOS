<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Pagination\LengthAwarePaginator;

final class PaginationPayload
{
    /**
     * Convert Laravel paginator objects to plain JSON-safe payloads for Vue/Inertia.
     *
     * @return array<string, mixed>
     */
    public static function fromLengthAwarePaginator(LengthAwarePaginator $paginator): array
    {
        $arr = $paginator->toArray();
        $links = is_array($arr['links'] ?? null) ? $arr['links'] : [];

        return [
            'current_page' => (int) ($arr['current_page'] ?? 1),
            'data' => array_values(array_map(
                static fn ($row): array => json_decode(json_encode($row, JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR),
                $paginator->items()
            )),
            'first_page_url' => $arr['first_page_url'] ?? null,
            'from' => $arr['from'] ?? null,
            'last_page' => (int) ($arr['last_page'] ?? 1),
            'last_page_url' => $arr['last_page_url'] ?? null,
            'links' => array_values(array_map(
                static fn ($link): array => [
                    'url' => $link['url'] ?? null,
                    'label' => self::normalizeLabel((string) ($link['label'] ?? '')),
                    'active' => (bool) ($link['active'] ?? false),
                ],
                $links
            )),
            'next_page_url' => $arr['next_page_url'] ?? null,
            'path' => $arr['path'] ?? null,
            'per_page' => (int) ($arr['per_page'] ?? 0),
            'prev_page_url' => $arr['prev_page_url'] ?? null,
            'to' => $arr['to'] ?? null,
            'total' => (int) ($arr['total'] ?? 0),
        ];
    }

    private static function normalizeLabel(string $label): string
    {
        $decoded = trim(html_entity_decode(strip_tags($label), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $compact = preg_replace('/\s+/', ' ', $decoded);
        $value = $compact === null ? $decoded : trim($compact);

        return match ($value) {
            '« Previous', '‹ Previous', '&laquo; Previous' => 'Prev',
            'Next »', 'Next ›', 'Next &raquo;' => 'Next',
            default => $value,
        };
    }
}
