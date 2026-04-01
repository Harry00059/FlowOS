<?php

declare(strict_types=1);

namespace App\DTOs\Flow;

/**
 * @phpstan-type IntentRow array{type: string, data: array<string, mixed>, confidence: float}
 */
final class FlowIntentResult
{
    /** @var list<string> */
    public const MUTATING_INTENT_TYPES = [
        'UPDATE_STATUS',
        'PAYMENT_UPDATE',
        'CREATE_CUSTOMER',
        'CREATE_JOB',
    ];

    /**
     * @param  list<IntentRow>  $intents
     * @param  array<string, mixed>  $raw
     */
    public function __construct(
        public readonly array $intents,
        public readonly float $overallConfidence,
        public readonly array $raw,
        public readonly string $source,
    ) {}

    /**
     * @return list<IntentRow>
     */
    public static function isMutatingIntentType(string $type): bool
    {
        return in_array($type, self::MUTATING_INTENT_TYPES, true);
    }

    public function mutatingIntents(): array
    {
        $out = [];
        foreach ($this->intents as $intent) {
            if (self::isMutatingIntentType((string) ($intent['type'] ?? ''))) {
                $out[] = $intent;
            }
        }

        return $out;
    }

    /**
     * @return list<IntentRow>
     */
    public function readIntents(): array
    {
        $out = [];
        foreach ($this->intents as $intent) {
            if (in_array($intent['type'], ['GET_ORDERS', 'GET_PENDING', 'GET_INVOICES'], true)) {
                $out[] = $intent;
            }
        }

        return $out;
    }

    public function tier(): string
    {
        if ($this->overallConfidence < 0.6) {
            return 'ignore';
        }
        if ($this->overallConfidence <= 0.85) {
            return 'suggest';
        }

        return 'high';
    }

    /**
     * UI/action payloads for suggest-tier flows (preferred over plain strings).
     *
     * @return list<array{label: string, intent_type: string, data: array<string, mixed>}>
     */
    public function structuredSuggestions(): array
    {
        $out = [];
        foreach ($this->intents as $intent) {
            $type = (string) ($intent['type'] ?? '');
            $data = isset($intent['data']) && is_array($intent['data']) ? $intent['data'] : [];

            if ($type === 'UPDATE_STATUS') {
                $st = (string) ($intent['data']['status'] ?? '');
                if ($st !== '') {
                    $out[] = [
                        'label' => sprintf('Mark as %s', $st),
                        'intent_type' => 'UPDATE_STATUS',
                        'data' => $data,
                    ];
                }
            } elseif ($type === 'PAYMENT_UPDATE') {
                $ps = (string) ($intent['data']['payment_status'] ?? '');
                $out[] = [
                    'label' => $ps !== '' ? sprintf('Record payment (%s)', $ps) : 'Record payment update',
                    'intent_type' => 'PAYMENT_UPDATE',
                    'data' => $data,
                ];
            } elseif ($type === 'GET_ORDERS') {
                $out[] = [
                    'label' => 'Show latest orders',
                    'intent_type' => 'GET_ORDERS',
                    'data' => [],
                ];
            } elseif ($type === 'GET_PENDING') {
                $out[] = [
                    'label' => 'Show pending orders',
                    'intent_type' => 'GET_PENDING',
                    'data' => [],
                ];
            } elseif ($type === 'GET_INVOICES') {
                $out[] = [
                    'label' => 'Show invoices',
                    'intent_type' => 'GET_INVOICES',
                    'data' => [],
                ];
            }
        }

        if ($out === []) {
            $out[] = [
                'label' => 'Try a clearer job update phrase.',
                'intent_type' => 'UNKNOWN',
                'data' => [],
            ];
        }

        return $out;
    }

    /**
     * @return list<string> Human-readable labels (backward compatible with simple UIs).
     */
    public function suggestions(): array
    {
        return array_values(array_map(
            static fn (array $s): string => (string) ($s['label'] ?? ''),
            $this->structuredSuggestions()
        ));
    }

    /**
     * @return list<string>
     */
    public function unknownTokens(): array
    {
        if (! isset($this->raw['unknown_tokens']) || ! is_array($this->raw['unknown_tokens'])) {
            return [];
        }

        $tokens = [];
        foreach ($this->raw['unknown_tokens'] as $t) {
            $tokens[] = (string) $t;
        }

        return $tokens;
    }

    public function primaryIntentLabel(): ?string
    {
        if ($this->intents === []) {
            return null;
        }

        return (string) ($this->intents[0]['type'] ?? null);
    }
}
