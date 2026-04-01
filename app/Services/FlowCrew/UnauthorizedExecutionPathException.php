<?php

declare(strict_types=1);

namespace App\Services\FlowCrew;

use RuntimeException;

final class UnauthorizedExecutionPathException extends RuntimeException
{
    public static function missingSeal(): self
    {
        return new self('Execution blocked: missing seal');
    }
}
