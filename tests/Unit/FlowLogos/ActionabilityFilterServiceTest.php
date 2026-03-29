<?php

declare(strict_types=1);

namespace Tests\Unit\FlowLogos;

use App\Services\FlowLogos\ActionabilityFilterService;
use Tests\TestCase;

final class ActionabilityFilterServiceTest extends TestCase
{
    public function test_it_ignores_noise_messages(): void
    {
        config()->set('flowlogos.noise_keywords', ['ok', 'thanks']);

        $service = new ActionabilityFilterService();

        $this->assertSame('ignore', $service->classify('ok'));
        $this->assertSame('ignore', $service->classify('thanks'));
    }

    public function test_it_marks_short_non_noise_as_maybe_actionable(): void
    {
        config()->set('flowlogos.noise_keywords', ['ok']);

        $service = new ActionabilityFilterService();

        $this->assertSame('maybe_actionable', $service->classify('run'));
    }

    public function test_it_marks_long_text_as_actionable(): void
    {
        $service = new ActionabilityFilterService();

        $this->assertSame('actionable', $service->classify('start printing job 1042'));
    }
}
