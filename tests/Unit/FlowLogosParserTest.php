<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\FlowLogos\FlowLogosCandidateRepository;
use App\Services\FlowLogos\FlowLogosParser;
use InvalidArgumentException;
use Tests\TestCase;

final class FlowLogosParserTest extends TestCase
{
    /** @return array{session_id: string, sender_id: string, job_id?: string} */
    private function meta(array $extra = []): array
    {
        return array_merge([
            'session_id' => 'sess-1',
            'sender_id' => 'emp-1',
        ], $extra);
    }

    private function parser(): FlowLogosParser
    {
        return new FlowLogosParser;
    }

    public function test_requires_session_and_sender_meta(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->parser()->parse('printer', []);
    }

    public function test_printer_instll_done_maps_object_action_status(): void
    {
        $r = $this->parser()->parse('printer instll done', $this->meta());

        $this->assertSame(['printer'], $r['object']);
        $this->assertSame('install', $r['action']);
        $this->assertSame('completed', $r['status']);
    }

    public function test_printer_fixd_is_status_not_command(): void
    {
        $r = $this->parser()->parse('printer fixd', $this->meta());

        $this->assertSame(['printer'], $r['object']);
        $this->assertNull($r['action']);
        $this->assertSame('fixed', $r['status']);
    }

    public function test_not_working_printer_yields_issue_status(): void
    {
        $r = $this->parser()->parse('not working printer', $this->meta());

        $this->assertSame(['printer'], $r['object']);
        $this->assertSame('issue', $r['status']);
    }

    public function test_advance_paid_gpay_amount(): void
    {
        $r = $this->parser()->parse('advance paid 2500 gpay', $this->meta());

        $this->assertSame('advance_paid', $r['payment']['status']);
        $this->assertSame('gpay', $r['payment']['mode']);
        $this->assertSame(2500, $r['payment']['amount']);
    }

    public function test_gc_job_id_extracted(): void
    {
        $r = $this->parser()->parse('GC-045 done', $this->meta());

        $this->assertSame('GC-045', $r['job_id']);
        $this->assertContains('job_id_extracted', $r['flags']);
        $this->assertSame('completed', $r['status']);
    }

    public function test_job_id_falls_back_to_meta_when_not_in_input(): void
    {
        $r = $this->parser()->parse('done', $this->meta(['job_id' => 'AB-999']));

        $this->assertSame('AB-999', $r['job_id']);
        $this->assertNotContains('job_id_extracted', $r['flags']);
    }

    public function test_multi_object_flag(): void
    {
        $r = $this->parser()->parse('printer laptop install', $this->meta());

        $this->assertSame(['printer', 'computer'], $r['object']);
        $this->assertContains('multi_object', $r['flags']);
    }

    public function test_not_configured_negation_unknown_drops_not(): void
    {
        $r = $this->parser()->parse('not configured', $this->meta());

        $this->assertContains('negation_unknown', $r['flags']);
        $this->assertSame(['configured'], $r['unknown_tokens']);
    }

    public function test_flags_are_list_not_associative(): void
    {
        $r = $this->parser()->parse('printer laptop install', $this->meta());

        $this->assertIsList($r['flags']);
        $this->assertContains('multi_object', $r['flags']);
    }

    public function test_ambiguous_multiple_commands(): void
    {
        $r = $this->parser()->parse('install check printer', $this->meta());

        $this->assertContains('ambiguous', $r['flags']);
    }

    public function test_normalize_tokens_uses_ai_candidate_after_dictionary(): void
    {
        $repo = new class implements FlowLogosCandidateRepository
        {
            public function getCanonicalCandidate(string $token): ?string
            {
                return match ($token) {
                    'customtoken' => 'printer',
                    default => null,
                };
            }
        };

        $parser = new FlowLogosParser(null, $repo);
        $out = $parser->normalizeTokens(['customtoken']);

        $this->assertSame(['printer'], $out);
    }
}
