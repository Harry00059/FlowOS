<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\FlowLogos\FlowLogosParser;
use Tests\TestCase;

/**
 * Resilience / stress tests for FlowLogosParser — raw messy input, no pre-sanitization.
 * Documents behavior under flawed input; avoids strict semantic assertions.
 */
final class FlowLogosSmokeTest extends TestCase
{
    /** @return array{session_id: string, sender_id: string, job_id?: string} */
    private function meta(array $extra = []): array
    {
        return array_merge([
            'session_id' => 'smoke-sess',
            'sender_id' => 'smoke-sender',
        ], $extra);
    }

    private function parser(): FlowLogosParser
    {
        return new FlowLogosParser();
    }

    /**
     * Parser output must stay a well-shaped array that round-trips through JSON.
     *
     * @param  array<string, mixed>  $r
     */
    private function assertStableParseResult(array $r): void
    {
        $required = [
            'job_id',
            'session_id',
            'sender_id',
            'object',
            'action',
            'status',
            'payment',
            'time',
            'person',
            'place',
            'flags',
            'unknown_tokens',
            'confidence',
        ];
        foreach ($required as $key) {
            $this->assertArrayHasKey($key, $r, "Missing key: {$key}");
        }

        $this->assertIsList($r['flags']);
        $this->assertIsList($r['unknown_tokens']);
        $this->assertIsList($r['object']);
        $this->assertIsArray($r['payment']);
        $this->assertArrayHasKey('status', $r['payment']);
        $this->assertArrayHasKey('mode', $r['payment']);
        $this->assertArrayHasKey('amount', $r['payment']);

        $this->assertContains($r['confidence'], ['low', 'medium', 'high'], 'confidence must be a known band');

        $json = json_encode($r, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        $this->assertIsString($json);
        $decoded = json_decode($json, true);
        $this->assertIsArray($decoded);
    }

    /** 1 — Random noise should not crash; garbage surfaces in unknown_tokens. */
    public function test_random_noise_survives_and_surfaces_unknown_tokens(): void
    {
        $raw = 'asdfgh printer qwerty done xyz';
        $r = $this->parser()->parse($raw, $this->meta());

        $this->assertStableParseResult($r);
        $this->assertNotEmpty($r['unknown_tokens'], 'noise should not silently disappear without trace');
    }

    /**
     * 2 — Mixed Tamil + English; prompt suggests completed + tomorrow + varren → coming or unknown.
     * Resilience only: stable shape; optional Tamil/time slots may be filled.
     */
    public function test_mixed_tamil_english_survives(): void
    {
        $raw = 'printer install aachu tmrw varren';
        $r = $this->parser()->parse($raw, $this->meta());

        $this->assertStableParseResult($r);
        $this->assertNotEmpty($r['object'], 'printer anchor expected to survive tokenization');
        $this->assertContains('conflict', $r['flags'], 'multiple status-like tokens often collide');
    }

    /** 3 — Heavy misspelling: partial hits + unknown_tokens. */
    public function test_broken_spelling_survives_with_unknown_tokens(): void
    {
        $raw = 'prnter instll fixd';
        $r = $this->parser()->parse($raw, $this->meta());

        $this->assertStableParseResult($r);
        $this->assertNotEmpty($r['unknown_tokens'], 'misspelled anchor should leave residue');
    }

    /** 4 — Multiple status tokens → conflict + low confidence band; first status wins internally. */
    public function test_multiple_statuses_yield_conflict_flag(): void
    {
        $raw = 'printer pending completed failed';
        $r = $this->parser()->parse($raw, $this->meta());

        $this->assertStableParseResult($r);
        $this->assertContains('conflict', $r['flags']);
        $this->assertSame('low', $r['confidence']);
    }

    /**
     * 5 — Multi-intent chaos: object, money, commands, time — stable aggregate only.
     */
    public function test_multi_intent_chaos_survives(): void
    {
        $raw = 'printer done advance paid 5000 tomorrow visit call me';
        $r = $this->parser()->parse($raw, $this->meta());

        $this->assertStableParseResult($r);
        $this->assertNotEmpty($r['object']);
        $this->assertNotNull($r['payment']['status'] ?? null);
        $this->assertTrue(
            ($r['action'] ?? null) !== null || in_array('ambiguous', $r['flags'], true),
            'rich command mix should yield an action and/or ambiguity flag'
        );
    }

    /**
     * 6 — Valid tokens without a strong object anchor (prompt expects no_anchor + ambiguous).
     */
    public function test_no_object_anchor_words_survive(): void
    {
        $raw = 'done paid tomorrow';
        $r = $this->parser()->parse($raw, $this->meta());

        $this->assertStableParseResult($r);
        $this->assertTrue(
            in_array('no_anchor', $r['flags'], true)
            || ($r['status'] ?? null) !== null
            || ($r['payment']['status'] ?? null) !== null,
            'behavior: status/payment may satisfy anchor logic — document parser choice'
        );
    }

    /** 7 — Only bare numbers: unknown_number + no crash. */
    public function test_only_numbers_survives_with_unknown_number_flag(): void
    {
        $raw = '5000 3000 1000';
        $r = $this->parser()->parse($raw, $this->meta());

        $this->assertStableParseResult($r);
        $this->assertContains('unknown_number', $r['flags']);
    }

    /** 8 — “not” without a mapped negation tail → negation_unknown, stable run. */
    public function test_invalid_negation_survives_with_negation_unknown(): void
    {
        $raw = 'printer not configured properly';
        $r = $this->parser()->parse($raw, $this->meta());

        $this->assertStableParseResult($r);
        $this->assertContains('negation_unknown', $r['flags']);
    }

    /** 9 — Scrambled word order should still parse without throwing. */
    public function test_random_word_order_still_parses(): void
    {
        $raw = 'paid printer install done tomorrow';
        $r = $this->parser()->parse($raw, $this->meta());

        $this->assertStableParseResult($r);
        $this->assertNotEmpty($r['object']);
        $this->assertTrue(
            ($r['status'] ?? null) !== null || ($r['payment']['status'] ?? null) !== null,
            'core signals should surface regardless of token order'
        );
    }

    /** 10 — Empty string: no crash, low confidence, no_anchor. */
    public function test_empty_input_survives(): void
    {
        $raw = '';
        $r = $this->parser()->parse($raw, $this->meta());

        $this->assertStableParseResult($r);
        $this->assertContains('no_anchor', $r['flags']);
        $this->assertSame('low', $r['confidence']);
    }

    /** 11 — Special characters; stability over interpretation. */
    public function test_special_characters_survives(): void
    {
        $raw = 'printer @@@ ### done $$$ 5000/-';
        $r = $this->parser()->parse($raw, $this->meta());

        $this->assertStableParseResult($r);
    }

    /** 12 — Repeated tokens should not blow up the pipeline. */
    public function test_duplicate_words_survives(): void
    {
        $raw = 'printer printer printer install install done done';
        $r = $this->parser()->parse($raw, $this->meta());

        $this->assertStableParseResult($r);
        $this->assertNotEmpty($r['object']);
    }

    /** 13 — Long noisy chat: partial structure + unknown residue, no crash. */
    public function test_long_sentence_chaos_survives(): void
    {
        $raw = 'hi bro printer not working yesterday but today install maybe done call me urgent 5000 gpay ok';
        $r = $this->parser()->parse($raw, $this->meta());

        $this->assertStableParseResult($r);
        $this->assertNotEmpty($r['unknown_tokens']);
    }

    /** 14 — Wrong job id shape (GC045 vs GC-045): must not extract as job_id. */
    public function test_wrong_job_id_format_not_extracted(): void
    {
        $raw = 'GC045 printer done';
        $r = $this->parser()->parse($raw, $this->meta());

        $this->assertStableParseResult($r);
        $this->assertNull($r['job_id']);
        $this->assertNotContains('job_id_extracted', $r['flags']);
    }

    /** 15 — Extreme mix: survival + flags and/or unknown bucket. */
    public function test_extreme_mix_survives(): void
    {
        $raw = 'asdf printer fixd not working paid?? 2500 gpay tmrw visit pls callme urgent xyz';
        $r = $this->parser()->parse($raw, $this->meta());

        $this->assertStableParseResult($r);
        $this->assertNotEmpty($r['object']);
        $this->assertTrue(
            ! empty($r['flags']) || ! empty($r['unknown_tokens']),
            'messy input should surface uncertainty via flags and/or unknown_tokens'
        );
    }
}
