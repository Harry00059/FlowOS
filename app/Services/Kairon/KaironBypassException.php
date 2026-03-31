<?php

declare(strict_types=1);

namespace App\Services\Kairon;

use RuntimeException;

final class KaironBypassException extends RuntimeException
{
    public static function executionNotSealed(): self
    {
        return new self('Kairon: mutation blocked — execution was not sealed after gate approval.');
    }

    public static function bypassAttempt(string $detail = ''): self
    {
        $msg = 'Kairon: BYPASS_ATTEMPT — strict execution guard triggered.';
        if ($detail !== '') {
            $msg .= ' '.$detail;
        }

        return new self($msg);
    }

    public static function stateDrift(string $detail = ''): self
    {
        $msg = 'Kairon: decision drift — execution-time state no longer matches gate snapshot.';
        if ($detail !== '') {
            $msg .= ' '.$detail;
        }

        return new self($msg);
    }
}

