<?php

declare(strict_types=1);

namespace App\Services\FlowCrew\Execution;

/**
 * Outcome of a FlowAegis execution verifier.
 */
final class FlowAegisVerificationResult
{
    /**
     * @param  list<string>  $anomalies
     */
    public function __construct(
        public readonly bool $isVerified,
        public readonly string $reason,
        public readonly array $anomalies = [],
    ) {}

    /**
     * @return array{is_verified: bool, reason: string, anomalies: list<string>}
     */
    public function toArray(): array
    {
        return [
            'is_verified' => $this->isVerified,
            'reason' => $this->reason,
            'anomalies' => array_values($this->anomalies),
        ];
    }
}
