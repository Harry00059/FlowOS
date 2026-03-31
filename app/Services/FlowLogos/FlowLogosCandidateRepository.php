<?php

declare(strict_types=1);

namespace App\Services\FlowLogos;

interface FlowLogosCandidateRepository
{
    /**
     * Suggested canonical for a raw token from the learning layer.
     * Implementations MUST NOT replace dictionary entries (the parser checks dictionary first).
     */
    public function getCanonicalCandidate(string $token): ?string;
}
