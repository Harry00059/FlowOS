<?php

declare(strict_types=1);

namespace App\Services\FlowLogos;

use InvalidArgumentException;

final class FlowLogosParser
{
    /** @var array<string, string> */
    private array $canonicalMap = [];

    /** @var array<string, string> */
    private array $types = [];

    /** @var array<string, string> */
    private array $phrases = [];

    /** @var array<string, string> */
    private array $negation = [];

    private string $jobPattern = '';

    /** @var list<string> */
    private array $paymentModes = [];

    public function __construct(
        ?array $dictionary = null,
        private readonly ?FlowLogosCandidateRepository $candidates = null,
    ) {
        $dict = $dictionary ?? (array) config('flowlogos_dictionary_v2', []);
        $this->canonicalMap = (array) ($dict['canonical_map'] ?? []);
        $this->types = (array) ($dict['types'] ?? []);
        $this->phrases = (array) ($dict['phrases'] ?? []);
        $this->negation = (array) ($dict['negation'] ?? []);
        $this->jobPattern = (string) ($dict['job_pattern'] ?? '/[A-Z]{2}-[0-9]{3}/');
        $this->paymentModes = array_values((array) ($dict['payment_modes'] ?? []));
    }

    /**
     * @param  list<string>  $tokens
     * @return list<string>
     */
    public function normalizeTokens(array $tokens): array
    {
        $out = [];
        foreach ($tokens as $token) {
            $t = (string) $token;
            if (isset($this->canonicalMap[$t])) {
                $out[] = $this->canonicalMap[$t];

                continue;
            }
            if ($this->candidates !== null) {
                $candidate = $this->candidates->getCanonicalCandidate($t);
                if ($candidate !== null && $candidate !== '') {
                    $out[] = $candidate;

                    continue;
                }
            }
            $out[] = $t;
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $meta
     * @return array{
     *     job_id: string|null,
     *     session_id: string,
     *     sender_id: string,
     *     object: list<string>,
     *     action: string|null,
     *     status: string|null,
     *     payment: array{status: string|null, mode: string|null, amount: float|int|string|null},
     *     time: string|null,
     *     person: string|null,
     *     place: string|null,
     *     flags: list<string>,
     *     unknown_tokens: list<string>,
     *     confidence: string
     * }
     */
    public function parse(string $input, array $meta): array
    {
        if (! isset($meta['session_id'], $meta['sender_id'])) {
            throw new InvalidArgumentException('session_id and sender_id are required.');
        }

        /** @var list<string> $flags */
        $flags = [];

        // Pipeline order (strict): 1 tokenize → 2 normalize → 3 phrase_match → 4 negation
        // → 5 classify → 6 context_build → 7 post_process → 8 validation → 9 output
        // (control word rule applied after post_process, before validation)
        $tokens = $this->tokenize($input);
        $tokens = $this->normalizeTokens($tokens);
        $tokens = $this->phraseMatch($tokens);
        $tokens = $this->negation($tokens, $flags);
        $classified = $this->classify($tokens);
        $context = $this->contextBuild($classified, $tokens, $flags);
        $context = $this->postProcess($input, $meta, $tokens, $classified, $context, $flags);
        $context = $this->applyControlRule($context, $flags);
        $this->validation($flags, $context);

        return $this->output($meta, $context, $flags);
    }

    /**
     * @param  list<string>  $flags
     */
    private function addFlag(array &$flags, string $name): void
    {
        if (! in_array($name, $flags, true)) {
            $flags[] = $name;
        }
    }

    /**
     * @return list<string>
     */
    private function tokenize(string $input): array
    {
        $input = trim(mb_strtolower($input));
        if ($input === '') {
            return [];
        }

        $parts = preg_split('/\s+/u', $input, -1, PREG_SPLIT_NO_EMPTY);

        return is_array($parts) ? array_values($parts) : [];
    }

    /**
     * @param  list<string>  $tokens
     * @return list<string>
     */
    private function phraseMatch(array $tokens): array
    {
        $out = [];
        $i = 0;
        $n = count($tokens);
        while ($i < $n) {
            $matched = false;
            foreach ([3, 2] as $len) {
                if ($i + $len > $n) {
                    continue;
                }
                $slice = array_slice($tokens, $i, $len);
                $key = implode(' ', $slice);
                if (isset($this->phrases[$key])) {
                    $out[] = $this->phrases[$key];
                    $i += $len;
                    $matched = true;
                    break;
                }
            }
            if (! $matched) {
                $out[] = $tokens[$i];
                $i++;
            }
        }

        return $out;
    }

    /**
     * @param  list<string>  $tokens
     * @param  list<string>  $flags
     * @return list<string>
     */
    private function negation(array $tokens, array &$flags): array
    {
        $out = [];
        for ($i = 0, $n = count($tokens); $i < $n; $i++) {
            if ($tokens[$i] === 'not' && $i + 1 < $n) {
                $next = $tokens[$i + 1];
                if (isset($this->negation[$next])) {
                    $out[] = $this->negation[$next];
                    $i++;

                    continue;
                }
                $this->addFlag($flags, 'negation_unknown');
                $out[] = $next;
                $i++;

                continue;
            }
            $out[] = $tokens[$i];
        }

        return $out;
    }

    /**
     * @param  list<string>  $tokens
     * @return list<array{token: string, type: string|null}>
     */
    private function classify(array $tokens): array
    {
        $out = [];
        foreach ($tokens as $token) {
            $type = $this->types[$token] ?? null;
            $out[] = ['token' => $token, 'type' => $type];
        }

        return $out;
    }

    /**
     * @param  list<array{token: string, type: string|null}>  $classified
     * @param  list<string>  $tokens
     * @param  list<string>  $flags
     * @return array<string, mixed>
     */
    private function contextBuild(array $classified, array $tokens, array &$flags): array
    {
        $context = [
            'object' => [],
            'action' => null,
            'command_count' => 0,
            'status_list' => [],
            'status' => null,
            'payment_tokens' => [],
            'time' => null,
            'person' => null,
            'place' => null,
            'unknown_tokens' => [],
            'numeric_indices' => [],
        ];

        foreach ($classified as $idx => $row) {
            $token = $row['token'];
            $type = $row['type'];

            if (is_numeric($token)) {
                $context['numeric_indices'][] = $idx;

                continue;
            }

            if ($type === null) {
                $context['unknown_tokens'][] = $token;

                continue;
            }

            if ($type === 'object') {
                $context['object'][] = $token;
            } elseif ($type === 'command') {
                $context['command_count']++;
                if ($context['action'] === null) {
                    $context['action'] = $token;
                }
            } elseif ($type === 'status') {
                $context['status_list'][] = $token;
            } elseif ($type === 'money') {
                $context['payment_tokens'][] = $token;
            } elseif ($type === 'time') {
                $context['time'] = $token;
            } elseif ($type === 'person') {
                $context['person'] = $token;
            } elseif ($type === 'place') {
                $context['place'] = $token;
            } else {
                $context['unknown_tokens'][] = $token;
            }
        }

        if (count($context['status_list']) > 1) {
            $this->addFlag($flags, 'conflict');
            $context['status'] = $context['status_list'][0] ?? null;
        } elseif (count($context['status_list']) === 1) {
            $context['status'] = $context['status_list'][0];
        }

        if (count($context['object']) > 1) {
            $this->addFlag($flags, 'multi_object');
        }

        return $context;
    }

    /**
     * @param  list<string>  $tokens
     * @param  list<array{token: string, type: string|null}>  $classified
     * @param  array<string, mixed>  $context
     * @param  list<string>  $flags
     * @return array<string, mixed>
     */
    private function postProcess(string $originalInput, array $meta, array $tokens, array $classified, array $context, array &$flags): array
    {
        $jobId = null;
        if (preg_match($this->jobPattern, $originalInput, $m) === 1) {
            $jobId = (string) $m[0];
            $this->addFlag($flags, 'job_id_extracted');
        } elseif (isset($meta['job_id']) && $meta['job_id'] !== null && (string) $meta['job_id'] !== '') {
            $jobId = (string) $meta['job_id'];
        }

        $context['job_id'] = $jobId;

        $payment = [
            'status' => null,
            'mode' => null,
            'amount' => null,
        ];

        if (in_array('advance_paid', $context['payment_tokens'], true)) {
            $payment['status'] = 'advance_paid';
        } elseif (in_array('paid', $context['payment_tokens'], true)) {
            $payment['status'] = 'paid';
        } elseif (in_array('unpaid', $context['payment_tokens'], true)) {
            $payment['status'] = 'unpaid';
        }

        foreach ($tokens as $t) {
            if (in_array($t, $this->paymentModes, true)) {
                $payment['mode'] = $t;
                break;
            }
        }

        $hasUnknownNumber = false;
        foreach ($context['numeric_indices'] as $idx) {
            $nearMoney = false;
            foreach ([$idx - 1, $idx + 1] as $j) {
                if ($j < 0 || $j >= count($classified)) {
                    continue;
                }
                $neighborType = $classified[$j]['type'] ?? null;
                if ($neighborType === 'money') {
                    $nearMoney = true;
                    break;
                }
            }
            $token = $classified[$idx]['token'];
            if ($nearMoney) {
                if ($payment['amount'] === null) {
                    $payment['amount'] = str_contains((string) $token, '.')
                        ? (float) $token
                        : (int) $token;
                }
            } else {
                $hasUnknownNumber = true;
            }
        }
        if ($hasUnknownNumber) {
            $this->addFlag($flags, 'unknown_number');
        }

        $context['payment'] = $payment;

        return $context;
    }

    /**
     * @param  array<string, mixed>  $context
     * @param  list<string>  $flags
     * @return array<string, mixed>
     */
    private function applyControlRule(array $context, array &$flags): array
    {
        if (($context['action'] ?? null) === 'control' && count($context['object']) === 0) {
            $this->addFlag($flags, 'weak_command');
            $context['action'] = null;
        }

        return $context;
    }

    /**
     * @param  list<string>  $flags
     * @param  array<string, mixed>  $context
     */
    private function validation(array &$flags, array $context): void
    {
        $hasAnchor = count($context['object']) > 0
            || ($context['action'] ?? null) !== null
            || ($context['status'] ?? null) !== null;

        if (! $hasAnchor) {
            $this->addFlag($flags, 'no_anchor');
        }

        if (($context['command_count'] ?? 0) > 1) {
            $this->addFlag($flags, 'ambiguous');
        }

        if (count($context['object']) === 0
            && ($context['action'] ?? null) !== null
            && ($context['status'] ?? null) !== null) {
            $this->addFlag($flags, 'ambiguous');
        }

        $payment = $context['payment'] ?? [];
        $hasPayment = ($payment['status'] ?? null) !== null
            || ($payment['mode'] ?? null) !== null
            || ($payment['amount'] ?? null) !== null;
        if (($context['job_id'] ?? null) !== null && $hasPayment && count($context['object']) === 0) {
            $this->addFlag($flags, 'ambiguous');
        }
    }

    /**
     * @param  array<string, mixed>  $context
     * @param  list<string>  $flags
     * @return array<string, mixed>
     */
    private function output(array $meta, array $context, array $flags): array
    {
        $jobId = $context['job_id'] ?? null;

        $confidence = 'high';
        if (! empty($context['unknown_tokens'])) {
            $confidence = 'medium';
        }
        if (in_array('conflict', $flags, true) || in_array('no_anchor', $flags, true)) {
            $confidence = 'low';
        }
        if (count($flags) >= 2) {
            $confidence = 'low';
        }

        return [
            'job_id' => is_string($jobId) && $jobId !== '' ? $jobId : null,
            'session_id' => (string) $meta['session_id'],
            'sender_id' => (string) $meta['sender_id'],
            'object' => $context['object'],
            'action' => $context['action'],
            'status' => $context['status'],
            'payment' => $context['payment'] ?? ['status' => null, 'mode' => null, 'amount' => null],
            'time' => $context['time'],
            'person' => $context['person'],
            'place' => $context['place'],
            'flags' => array_values($flags),
            'unknown_tokens' => $context['unknown_tokens'],
            'confidence' => $confidence,
        ];
    }
}
