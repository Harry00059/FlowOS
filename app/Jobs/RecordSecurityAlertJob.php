<?php

declare(strict_types=1);

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

class RecordSecurityAlertJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [10, 30, 60, 120];

    /**
     * @param array<string,mixed> $context
     */
    public function __construct(private readonly string $event, private readonly array $context = [])
    {
        $this->onQueue('alerts');
    }

    public function handle(): void
    {
        Log::channel('security')->warning($this->event, $this->context);
    }
}
