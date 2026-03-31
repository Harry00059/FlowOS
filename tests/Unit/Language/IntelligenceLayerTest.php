<?php

declare(strict_types=1);

namespace Tests\Unit\Language;

use App\Services\Flow\FlowIntentService;
use App\Services\Language\ColloquialMatcher;
use App\Services\Language\FuzzyNormalizer;
use App\Support\Flow\ActionIntentNormalizer;
use App\Support\Flow\StatusIntentNormalizer;
use Illuminate\Support\Facades\Config;
use Tests\TestCase;

final class IntelligenceLayerTest extends TestCase
{
    public function test_fuzzy_normalizer_collapses_repeated_letters(): void
    {
        $this->assertSame('iruku', FuzzyNormalizer::normalizeWord('irukuuu'));
        $this->assertSame(['job', '301', 'iruku'], FuzzyNormalizer::normalizeSentence('job 301 irukuuu'));
    }

    public function test_colloquial_matcher_irukuu_maps_to_in_progress(): void
    {
        $tokens = FuzzyNormalizer::normalizeSentence('job 301 irukuuu');
        $this->assertSame(StatusIntentNormalizer::CANONICAL_IN_PROGRESS, ColloquialMatcher::matchStatus($tokens));
    }

    public function test_action_faulty_print_when_print_and_faulty(): void
    {
        $msg = 'do get print faulty';
        $tok = FuzzyNormalizer::normalizeSentence($msg);
        $r = ActionIntentNormalizer::detect($msg, $tok);
        $this->assertNotNull($r);
        $this->assertSame('FAULTY_PRINT', $r['action']);
        $this->assertGreaterThan(0.9, $r['confidence']);
    }

    public function test_action_alias_from_flow_action_aliases_config(): void
    {
        Config::set('flow_action_aliases', [
            'xrox' => ['canonical' => 'XEROX', 'auto_learned' => true],
        ]);
        try {
            $msg = 'xrox job 501';
            $tok = FuzzyNormalizer::normalizeSentence($msg);
            $r = ActionIntentNormalizer::detect($msg, $tok);
            $this->assertNotNull($r);
            $this->assertSame('XEROX', $r['action']);
        } finally {
            Config::set('flow_action_aliases', []);
        }
    }

    public function test_end_to_end_pack_includes_fuzzy_and_colloquial_status(): void
    {
        $pack = app(FlowIntentService::class)->processWithNormalizedContract(
            'job 301 irukuuu',
            ['thread_id' => 0, 'job_id' => 301, 'user_id' => 1],
        );
        $norm = $pack['normalized'] ?? [];
        $this->assertSame(StatusIntentNormalizer::CANONICAL_IN_PROGRESS, $norm['normalized_status'] ?? null);
        $this->assertSame('In Progress', $norm['status'] ?? null);
        $this->assertContains('iruku', $norm['fuzzy_tokens'] ?? []);
        $this->assertFalse($norm['learning_logged'] ?? true);
        $this->assertArrayHasKey('intent_resolved', $norm);
        $this->assertTrue((bool) ($norm['intent_resolved'] ?? false));
    }
}
