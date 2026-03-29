<?php

declare(strict_types=1);

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class RecordActivityLogJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 10;

    /**
     * @param array<string,mixed> $payload
     */
    public function __construct(private readonly array $payload)
    {
        $this->onQueue('logging');
    }

    public function handle(): void
    {
        if (! Schema::hasTable('activity_log')) {
            return;
        }

        $row = $this->payload;
        if (Schema::hasColumn('activity_log', 'created_at') && ! isset($row['created_at'])) {
            $row['created_at'] = now();
        }

        DB::table('activity_log')->insert($row);
    }
}
