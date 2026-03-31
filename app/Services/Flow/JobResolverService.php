<?php

declare(strict_types=1);

namespace App\Services\Flow;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Resolves a numeric job id from free text when the user references "job {id}".
 * Validates existence in the jobs table; never creates rows.
 */
final class JobResolverService
{
    public function resolveFromText(string $input): ?int
    {
        $input = trim($input);
        if ($input === '' || ! $this->jobsTableAvailable()) {
            return null;
        }

        if (! preg_match('/\bjob\s*(\d+)\b/iu', $input, $m)) {
            return null;
        }

        $id = (int) ($m[1]);
        if ($id <= 0) {
            return null;
        }

        try {
            return DB::table('jobs')->where('id', $id)->exists() ? $id : null;
        } catch (\Throwable) {
            return null;
        }
    }

    private function jobsTableAvailable(): bool
    {
        try {
            return Schema::hasTable('jobs');
        } catch (\Throwable) {
            return false;
        }
    }
}
