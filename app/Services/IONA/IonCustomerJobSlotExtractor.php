<?php

declare(strict_types=1);

namespace App\Services\IONA;

/**
 * Fills create_customer / create_job slots from raw text. No database access.
 */
final class IonCustomerJobSlotExtractor
{
    /**
     * @param  array<string, mixed>  $merged
     * @return array<string, mixed>
     */
    public function enrich(array $merged, string $rawMessage): array
    {
        $intent = strtolower(trim((string) ($merged['intent'] ?? '')));
        if ($intent !== 'create_customer' && $intent !== 'create_job') {
            return $merged;
        }

        $entities = isset($merged['entities']) && is_array($merged['entities']) ? $merged['entities'] : [];

        if ($intent === 'create_customer') {
            $entities = array_merge($entities, $this->slotsForCreateCustomer($rawMessage, $entities));
        } else {
            $entities = array_merge($entities, $this->slotsForCreateJob($rawMessage, $entities));
        }

        $merged['entities'] = array_filter(
            $entities,
            static fn (mixed $v): bool => $v !== null && $v !== ''
        );

        return $merged;
    }

    /**
     * @param  array<string, mixed>  $entities
     * @return array<string, mixed>
     */
    private function slotsForCreateCustomer(string $rawMessage, array $entities): array
    {
        $out = [];
        $pm = [];
        $matched = false;
        if (trim((string) ($entities['phone'] ?? '')) === ''
            && preg_match('/\b(?:add|create)\s+customer\s+(.+)$/iu', $rawMessage, $tailM) === 1) {
            $custTail = trim($tailM[1]);
            if (preg_match('/\s+(\+?\d[\d\s\-]{7,14}\d)\s*$/u', $custTail, $pm) === 1) {
                $digits = preg_replace('/\D+/', '', $pm[1]) ?? '';
                if (strlen($digits) >= 10) {
                    $out['phone'] = substr($digits, -10);
                    $matched = true;
                }
            }
        }
        if (! $matched && trim((string) ($entities['phone'] ?? '')) === ''
            && preg_match('/(\+?\d[\d\s\-]{7,14}\d)/u', $rawMessage, $pm) === 1) {
            $digits = preg_replace('/\D+/', '', $pm[1]) ?? '';
            if (strlen($digits) >= 10) {
                $out['phone'] = substr($digits, -10);
            }
        }
        $name = trim((string) ($entities['name'] ?? ''));
        if ($name === '') {
            $name = trim((string) ($entities['customer'] ?? ''));
        }
        if ($name === '' && preg_match('/\b(?:add|create)\s+customer\s+(.+)$/iu', $rawMessage, $m) === 1) {
            $tail = trim($m[1]);
            if (($out['phone'] ?? '') !== '' && isset($pm[1]) && $tail !== '') {
                $tail = trim(str_ireplace($pm[1], '', $tail));
            }
            if (preg_match('/\baddress\s+(.+)$/iu', $tail, $am) === 1) {
                $out['address'] = trim($am[1]);
                $tail = trim(preg_replace('/\baddress\s+.+$/iu', '', $tail) ?? $tail);
            }
            $tail = trim(preg_replace('/(\+?\d[\d\s\-]{7,14}\d)/u', '', $tail) ?? $tail);
            $name = trim(preg_replace('/\s+/', ' ', $tail) ?? '');
        }
        if ($name !== '') {
            $out['name'] = $name;
            if (empty($entities['customer'])) {
                $out['customer'] = $name;
            }
        }
        if (! empty($entities['address']) && empty($out['address'])) {
            $out['address'] = (string) $entities['address'];
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $entities
     * @return array<string, mixed>
     */
    private function slotsForCreateJob(string $rawMessage, array $entities): array
    {
        $out = [];
        if (preg_match('/\bcreate\s+job\s+for\s+(.+)$/iu', $rawMessage, $m) !== 1) {
            return $out;
        }
        $rest = trim($m[1]);
        if (preg_match('/\b(?:on|by)\s+(\d{1,2}[\/\-]\d{1,2}[\/\-]\d{2,4}|\d{4}[\/\-]\d{1,2}[\/\-]\d{1,2})\b/u', $rest, $dm) === 1) {
            $out['event_date'] = $dm[1];
            $rest = trim(str_replace($dm[0], '', $rest));
        }
        if (preg_match('/^(?:customer|cust\.?)\s*#?\s*(\d+)\s+(.+)$/iu', $rest, $mid) === 1) {
            $cid = (int) $mid[1];
            if ($cid > 0) {
                $out['customer_id'] = $cid;
            }
            $out['job_type'] = trim($mid[2]);

            return $out;
        }
        $parts = preg_split('/\s+/u', $rest, 2) ?: [];
        $cname = trim((string) ($parts[0] ?? ''));
        $jt = isset($parts[1]) ? trim((string) $parts[1]) : '';
        if ($cname !== '') {
            $out['customer_name'] = $cname;
        }
        if ($jt !== '') {
            $out['job_type'] = $jt;
        }

        return $out;
    }
}
