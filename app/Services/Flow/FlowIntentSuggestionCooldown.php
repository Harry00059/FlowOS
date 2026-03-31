<?php

declare(strict_types=1);

namespace App\Services\Flow;

use Illuminate\Support\Facades\Cache;

/**
 * Suppresses repeated suggestion payloads for the same intent shape within a short window.
 */
final class FlowIntentSuggestionCooldown
{
    private const TTL_SECONDS = 120;

    /**
     * @param  list<array{type: string, data?: array<string, mixed>, confidence?: float}>  $intents
     */
    public function intentsFingerprint(array $intents): string
    {
        $norm = [];
        foreach ($intents as $intent) {
            $data = isset($intent['data']) && is_array($intent['data']) ? $intent['data'] : [];
            ksort($data);
            $norm[] = [
                'type' => (string) ($intent['type'] ?? ''),
                'data' => $data,
            ];
        }
        usort($norm, static fn (array $a, array $b): int => strcmp(json_encode($a) ?: '', json_encode($b) ?: ''));

        try {
            $payload = json_encode($norm, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            $payload = serialize($norm);
        }

        return hash('sha256', $payload);
    }

    /**
     * @param  list<array{type: string, data?: array<string, mixed>, confidence?: float}>  $intents
     */
    public function shouldSuppress(int $threadId, array $intents): bool
    {
        if ($intents === []) {
            return false;
        }

        $hash = $this->intentsFingerprint($intents);
        $key = $this->cacheKey($threadId, $hash);

        return Cache::has($key);
    }

    /**
     * @param  list<array{type: string, data?: array<string, mixed>, confidence?: float}>  $intents
     */
    public function recordShown(int $threadId, array $intents): void
    {
        if ($intents === []) {
            return;
        }

        $hash = $this->intentsFingerprint($intents);
        $key = $this->cacheKey($threadId, $hash);
        Cache::put($key, now()->getTimestamp(), now()->addSeconds(self::TTL_SECONDS));
    }

    private function cacheKey(int $threadId, string $intentHash): string
    {
        return sprintf('flow_intent:suggest_cooldown:%d:%s', $threadId, $intentHash);
    }
}
