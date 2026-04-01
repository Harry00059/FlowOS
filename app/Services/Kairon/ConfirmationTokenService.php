<?php

declare(strict_types=1);

namespace App\Services\Kairon;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Replay-safe confirmation tokens for Kairon / FlowCrew resume flows (short-lived cache).
 */
final class ConfirmationTokenService
{
    private const CACHE_PREFIX = 'flowcrew:confirm:';

    private const TTL_SECONDS = 300;

    /**
     * @param  array<string, mixed>  $payload  Must include resumable context; intent, user_id merged by {@see generate()}.
     */
    public function generate(array $payload): string
    {
        $token = Str::random(48);
        $userId = (int) ($payload['user_id'] ?? 0);
        $intent = $payload['intent'] ?? null;
        unset($payload['user_id'], $payload['intent']);

        $stored = array_merge($payload, [
            'intent' => is_array($intent) ? $intent : [],
            'user_id' => $userId,
            'expires_at' => time() + self::TTL_SECONDS,
        ]);

        Cache::put(self::CACHE_PREFIX.$token, $stored, self::TTL_SECONDS);

        return $token;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function validate(string $token): ?array
    {
        $token = trim($token);
        if ($token === '') {
            return null;
        }

        $row = Cache::pull(self::CACHE_PREFIX.$token);
        if (! is_array($row)) {
            return null;
        }

        $expiresAt = (int) ($row['expires_at'] ?? 0);
        if ($expiresAt <= time()) {
            return null;
        }

        return $row;
    }
}
