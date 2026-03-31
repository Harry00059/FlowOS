<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Support\Smoke\DivisionSmokeFixture;
use Illuminate\Console\Command;
use Throwable;

final class KaironDivisionSmokeSeed extends Command
{
    protected $signature = 'kairon:division-smoke-seed';

    protected $description = 'Seed division smoke employees (gc_emp_1, cp_emp_1, dc_emp_1) and jobs 301–303, 401–402, 501–502';

    public function handle(): int
    {
        try {
            DivisionSmokeFixture::seed();
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info('Division smoke fixtures are ready (employees + jobs).');

        return self::SUCCESS;
    }
}
