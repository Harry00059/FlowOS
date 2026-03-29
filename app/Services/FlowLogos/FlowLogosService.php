<?php

declare(strict_types=1);

namespace App\Services\FlowLogos;

final class FlowLogosService
{
    /** @var array<string, array{keywords:list<string>,status_words?:array<string,string>}> */
    private const RULES = [
        'UPDATE_STATUS' => [
            'keywords' => ['mark', 'update', 'change', 'set'],
            'status_words' => [
                'done' => 'Completed',
                'complete' => 'Completed',
                'completed' => 'Completed',
                'pending' => 'Pending',
                'printing' => 'Printing',
                'in progress' => 'In Progress',
                'on hold' => 'On Hold',
            ],
        ],
        'GET_ORDERS' => [
            'keywords' => ['show', 'list', 'get', 'order', 'orders', 'job', 'jobs'],
        ],
        'GET_PENDING' => [
            'keywords' => ['pending', 'remaining'],
        ],
    ];

    /**
     * @return array{intent:string,entity:string,entity_id:int|null,payload:array<string,mixed>,confidence:float}
     */
    public function parse(string $message): array
    {
        $text = trim(mb_strtolower($message));

        if ($text === '') {
            return $this->unknown();
        }

        if ($this->matchesKeywords($text, self::RULES['GET_PENDING']['keywords'])) {
            return [
                'intent' => 'GET_PENDING',
                'entity' => 'order',
                'entity_id' => null,
                'payload' => [
                    'status' => 'Pending',
                ],
                'confidence' => 0.9,
            ];
        }

        if ($this->matchesKeywords($text, self::RULES['GET_ORDERS']['keywords'])) {
            return [
                'intent' => 'GET_ORDERS',
                'entity' => 'order',
                'entity_id' => null,
                'payload' => [],
                'confidence' => 0.88,
            ];
        }

        $status = $this->extractStatus($text);
        if ($status !== null && $this->matchesKeywords($text, self::RULES['UPDATE_STATUS']['keywords'])) {
            preg_match('/\b(?:order|job)\s*#?\s*(\d+)\b/', $text, $idMatch);
            $entityId = isset($idMatch[1]) ? (int) $idMatch[1] : null;

            return [
                'intent' => 'UPDATE_STATUS',
                'entity' => 'order',
                'entity_id' => $entityId,
                'payload' => [
                    'status' => $status,
                ],
                'confidence' => $entityId !== null ? 0.93 : 0.75,
            ];
        }

        return $this->unknown();
    }

    /**
     * @return array{intent:string,entity:string,entity_id:int|null,payload:array<string,mixed>,confidence:float}
     */
    private function unknown(): array
    {
        return [
            'intent' => 'UNKNOWN',
            'entity' => 'order',
            'entity_id' => null,
            'payload' => [],
            'confidence' => 0.0,
        ];
    }

    private function extractStatus(string $text): ?string
    {
        /** @var array<string, string> $map */
        $map = self::RULES['UPDATE_STATUS']['status_words'] ?? [];
        foreach ($map as $word => $status) {
            if (str_contains($text, $word)) {
                return $status;
            }
        }

        return null;
    }

    /**
     * @param  list<string>  $keywords
     */
    private function matchesKeywords(string $text, array $keywords): bool
    {
        foreach ($keywords as $word) {
            if (str_contains($text, $word)) {
                return true;
            }
        }

        return false;
    }
}
