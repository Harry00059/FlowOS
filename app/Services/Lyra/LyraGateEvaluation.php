<?php

declare(strict_types=1);

namespace App\Services\Lyra;

/**
 * Outcome of the Lyra interface permission layer (before FlowChat).
 *
 * @phpstan-type ResponseBody array{type: string, text: string, data?: array<string, mixed>, actions?: array<int, array<string, mixed>>}
 */
final readonly class LyraGateEvaluation
{
    /**
     * @param  list<string>  $intentTypes
     * @param  ResponseBody  $body  When blocked, client JSON body; when allowed, empty or ignored
     */
    public function __construct(
        public bool $allowed,
        public int $httpStatus,
        public array $body,
        public string $actionKind,
        public array $intentTypes,
        public ?string $blockReason,
    ) {}
}
