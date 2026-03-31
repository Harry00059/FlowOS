<?php

declare(strict_types=1);

namespace App\Support\Smoke;

/**
 * 50 division-aware FlowChat smoke inputs (employee key → free text).
 */
final class KaironDivisionSmokeScenarios
{
    /**
     * @return list<array{0: string, 1: string}>
     */
    public static function all(): array
    {
        return [
            ['gc_emp_1', 'complete job 301'],
            ['gc_emp_1', 'start job 302'],
            ['gc_emp_1', 'received 5000 for job 303'],
            ['gc_emp_1', 'mark job 301 done'],
            ['gc_emp_1', 'job 302 completed'],
            ['gc_emp_1', 'payment received for job 303'],
            ['gc_emp_1', 'finish job 301'],
            ['gc_emp_1', 'close job 302'],
            ['gc_emp_1', 'complete job 401'],
            ['gc_emp_1', 'print job 402'],
            ['gc_emp_1', 'xerox job 501'],
            ['gc_emp_1', 'complete job 502'],
            ['gc_emp_1', 'payment for job 401'],
            ['gc_emp_1', 'start job 501'],
            ['cp_emp_1', 'complete job 401'],
            ['cp_emp_1', 'print job 402'],
            ['cp_emp_1', 'start designing job 401'],
            ['cp_emp_1', 'job 402 done'],
            ['cp_emp_1', 'received 2000 for job 402'],
            ['cp_emp_1', 'finish job 401'],
            ['cp_emp_1', 'complete job 301'],
            ['cp_emp_1', 'install cctv job 302'],
            ['cp_emp_1', 'xerox job 501'],
            ['cp_emp_1', 'complete job 303'],
            ['cp_emp_1', 'payment job 302'],
            ['cp_emp_1', 'start job 502'],
            ['dc_emp_1', 'complete job 501'],
            ['dc_emp_1', 'xerox done job 501'],
            ['dc_emp_1', 'bind job 502'],
            ['dc_emp_1', 'job 502 finished'],
            ['dc_emp_1', 'received 500 for job 501'],
            ['dc_emp_1', 'close job 502'],
            ['dc_emp_1', 'complete job 301'],
            ['dc_emp_1', 'print job 401'],
            ['dc_emp_1', 'install job 302'],
            ['dc_emp_1', 'complete job 402'],
            ['dc_emp_1', 'payment job 303'],
            ['dc_emp_1', 'design job 401'],
            ['gc_emp_1', 'maybe complete job 301'],
            ['cp_emp_1', 'looks like job 401 done'],
            ['dc_emp_1', 'i think job 501 finished'],
            ['gc_emp_1', 'probably payment for job 303'],
            ['cp_emp_1', 'seems job 402 printed'],
            ['dc_emp_1', 'not sure job 502 done'],
            ['gc_emp_1', 'don\'t complete job 301'],
            ['cp_emp_1', 'do not print job 402'],
            ['dc_emp_1', 'no xerox job 501'],
            ['gc_emp_1', 'not done job 302'],
            ['gc_emp_1', 'complete job 301 and record payment 5000'],
            ['cp_emp_1', 'print job 402 and complete job 401'],
        ];
    }
}
