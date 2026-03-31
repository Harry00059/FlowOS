<?php

declare(strict_types=1);

namespace App\Services\FlowLogos;

final class FlowLogosService
{
    /**
     * FlowChat: natural language → strict command shape (validator + executor).
     *
     * @return array{
     *     intent: string,
     *     entity: string,
     *     entity_id: int|null,
     *     payload: array<string, mixed>,
     *     confidence: float
     * }
     */
    public function parseFlowChatCommand(string $message): array
    {
        $normalized = mb_strtolower(trim($message));
        if ($normalized === '') {
            return $this->flowChatUnknown();
        }

        if ($this->phraseListMatches($normalized, (array) config('flowlogos.flowchat_pending_orders', []))) {
            return $this->flowChatIntent('GET_PENDING', null, [], 0.88);
        }

        if ($this->phraseListMatches($normalized, (array) config('flowlogos.flowchat_list_orders', []))) {
            return $this->flowChatIntent('GET_ORDERS', null, [], 0.88);
        }

        if ($this->looksLikeStatusUpdate($normalized)) {
            return $this->parseFlowChatStatusUpdate($normalized);
        }

        return $this->flowChatUnknown();
    }

    /**
     * @return array{intent:string|null, score:int, unknown_words:list<string>}
     */
    public function parse(string $message): array
    {
        $normalized = mb_strtolower(trim($message));
        $intentKeywords = (array) config('flowlogos.intent_keywords', []);

        $bestIntent = null;
        $bestScore = 0;

        foreach ($intentKeywords as $intent => $phrases) {
            foreach ((array) $phrases as $phrase) {
                $phraseNorm = mb_strtolower(trim((string) $phrase));
                if ($phraseNorm === '') {
                    continue;
                }
                if (str_contains($normalized, $phraseNorm)) {
                    $score = min(100, max(35, mb_strlen($phraseNorm) * 4));
                    if ($score > $bestScore) {
                        $bestScore = $score;
                        $bestIntent = (string) $intent;
                    }
                }
            }
        }

        $words = preg_split('/\s+/u', preg_replace('/[^\p{L}\p{N}\s\-]/u', ' ', $normalized) ?? '') ?: [];
        $knownWords = [];
        foreach ($intentKeywords as $phrases) {
            foreach ((array) $phrases as $phrase) {
                $knownWords = array_merge($knownWords, preg_split('/\s+/u', mb_strtolower((string) $phrase)) ?: []);
            }
        }
        $knownWords = array_values(array_unique(array_filter($knownWords, static fn (string $w): bool => $w !== '')));

        $unknownWords = [];
        foreach ($words as $word) {
            $w = trim((string) $word);
            if ($w === '' || mb_strlen($w) < 3) {
                continue;
            }
            if (! in_array($w, $knownWords, true)) {
                $unknownWords[] = $w;
            }
        }

        return [
            'intent' => $bestIntent,
            'score' => $bestScore,
            'unknown_words' => array_values(array_unique($unknownWords)),
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{intent:string,entity:string,entity_id:int|null,payload:array<string,mixed>,confidence:float}
     */
    private function flowChatIntent(string $intent, ?int $entityId, array $payload, float $confidence): array
    {
        return [
            'intent' => $intent,
            'entity' => 'order',
            'entity_id' => $entityId,
            'payload' => $payload,
            'confidence' => max(0.0, min(1.0, $confidence)),
        ];
    }

    /**
     * @return array{intent:string,entity:string,entity_id:int|null,payload:array<string,mixed>,confidence:float}
     */
    private function flowChatUnknown(): array
    {
        return $this->flowChatIntent('UNKNOWN', null, [], 0.35);
    }

    private function phraseListMatches(string $normalized, array $phrases): bool
    {
        foreach ($phrases as $phrase) {
            $p = mb_strtolower(trim((string) $phrase));
            if ($p !== '' && str_contains($normalized, $p)) {
                return true;
            }
        }

        return false;
    }

    private function looksLikeStatusUpdate(string $normalized): bool
    {
        $verbs = (array) config('flowlogos.flowchat_update_verbs', []);
        foreach ($verbs as $verb) {
            $v = mb_strtolower(trim((string) $verb));
            if ($v !== '' && preg_match('/\b'.preg_quote($v, '/').'\b/u', $normalized) === 1) {
                return true;
            }
        }

        if (preg_match('/\bstatus\b/u', $normalized) === 1) {
            return true;
        }

        foreach (array_keys((array) config('flowlogos.flowchat_status_synonyms', [])) as $syn) {
            $s = mb_strtolower(trim((string) $syn));
            if ($s !== '' && $this->normalizedContainsNeedle($normalized, $s)) {
                return true;
            }
        }

        return false;
    }

    private function normalizedContainsNeedle(string $haystack, string $needle): bool
    {
        $needle = trim($needle);
        if ($needle === '') {
            return false;
        }
        if (str_contains($needle, ' ')) {
            return str_contains($haystack, $needle);
        }
        if (mb_strlen($needle) >= 5) {
            return str_contains($haystack, $needle);
        }

        return preg_match('/\b'.preg_quote($needle, '/').'\b/u', $haystack) === 1;
    }

    /**
     * @return array{intent:string,entity:string,entity_id:int|null,payload:array<string,mixed>,confidence:float}
     */
    private function parseFlowChatStatusUpdate(string $normalized): array
    {
        $jobId = $this->extractFlowChatJobId($normalized);
        $status = $this->extractFlowChatStatus($normalized);

        if ($jobId !== null && $status !== null) {
            return $this->flowChatIntent('UPDATE_STATUS', $jobId, ['status' => $status], 0.92);
        }

        if ($jobId !== null) {
            return $this->flowChatIntent('UPDATE_STATUS', $jobId, ['status' => ''], 0.62);
        }

        if ($status !== null) {
            return $this->flowChatIntent('UPDATE_STATUS', null, ['status' => $status], 0.84);
        }

        return $this->flowChatIntent('UPDATE_STATUS', null, ['status' => ''], 0.78);
    }

    private function extractFlowChatJobId(string $normalized): ?int
    {
        if (preg_match('/(?:order|job)\s*#?\s*(\d+)/u', $normalized, $m) === 1) {
            return (int) $m[1];
        }
        if (preg_match('/#\s*(\d+)/u', $normalized, $m) === 1) {
            return (int) $m[1];
        }
        if (preg_match('/\b(?:mark|set)\s+(?:the\s+)?(?:order|job)\s+(\d+)\b/u', $normalized, $m) === 1) {
            return (int) $m[1];
        }
        if (preg_match('/\b(?:order|job)\s+(\d+)\s+(?:as|to)\b/u', $normalized, $m) === 1) {
            return (int) $m[1];
        }

        return null;
    }

    private function extractFlowChatStatus(string $normalized): ?string
    {
        /** @var array<string, string> $synonyms */
        $synonyms = (array) config('flowlogos.flowchat_status_synonyms', []);

        $bestLen = 0;
        $best = null;
        foreach ($synonyms as $needle => $canonical) {
            $n = mb_strtolower(trim((string) $needle));
            if ($n === '' || ! $this->normalizedContainsNeedle($normalized, $n)) {
                continue;
            }
            $len = mb_strlen($n);
            if ($len > $bestLen) {
                $bestLen = $len;
                $best = $canonical;
            }
        }

        $allowed = sst_job_allowed_statuses();
        foreach ($allowed as $label) {
            $l = mb_strtolower($label);
            if ($l !== '' && $this->normalizedContainsNeedle($normalized, $l)) {
                $len = mb_strlen($l);
                if ($len > $bestLen) {
                    $bestLen = $len;
                    $best = $label;
                }
            }
        }

        return $best;
    }
}
