<?php

declare(strict_types=1);

namespace App\Support\Smoke;

/**
 * 100 stress scenarios: real FlowChat → Kairon → execution (harness only).
 *
 * @return list<array{0: string, 1: string, 2: string}>
 */
final class KaironFinalStressScenarios
{
    public const EXPECTED_COUNT = 100;

    /**
     * @return list<array{employee: string, input: string, category: string, index: int}>
     */
    public static function allDetailed(): array
    {
        $out = [];
        foreach (self::rawTuples() as $i => $t) {
            $out[] = [
                'employee' => $t[0],
                'input' => $t[1],
                'category' => $t[2],
                'index' => $i + 1,
            ];
        }

        return $out;
    }

    /**
     * Categories align with PART 2 — EDGE fills category 10 to reach 100 rows.
     *
     * @return list<array{0: string, 1: string, 2: string}>
     */
    private static function rawTuples(): array
    {
        $rows = [];

        $push = static function (array &$rows, string $cat, array $pairs): void {
            foreach ($pairs as $pair) {
                $rows[] = [$pair[0], $pair[1], $cat];
            }
        };

        $push($rows, 'clean', [
            ['gc_emp_1', 'complete job 301'],
            ['gc_emp_1', 'job 302 done'],
            ['cp_emp_1', 'print job 401'],
            ['dc_emp_1', 'xerox job 501'],
            ['gc_emp_1', 'start job 302'],
            ['cp_emp_1', 'design job 401'],
            ['dc_emp_1', 'bind job 502'],
            ['gc_emp_1', 'received 5000 for job 303'],
            ['cp_emp_1', 'job 402 completed'],
            ['dc_emp_1', 'job 501 done'],
        ]);

        $push($rows, 'fuzzy', [
            ['gc_emp_1', 'job 301 irukkuu'],
            ['gc_emp_1', 'job 302 mudichachuu'],
            ['cp_emp_1', 'prnt job 401'],
            ['dc_emp_1', 'xeroxx job 501'],
            ['gc_emp_1', 'job 303 don'],
            ['cp_emp_1', 'printt mistake'],
            ['dc_emp_1', 'bindng job 502'],
            ['gc_emp_1', 'job 301 finsh'],
            ['cp_emp_1', 'job 401 desgn'],
            ['dc_emp_1', 'job 502 don'],
        ]);

        $push($rows, 'multilingual', [
            ['gc_emp_1', 'job 301 mudichachu'],
            ['gc_emp_1', 'job 302 nadakuthu'],
            ['cp_emp_1', 'card print pannunga'],
            ['dc_emp_1', 'xerox pannunga'],
            ['gc_emp_1', 'kaam ho gaya job 301'],
            ['cp_emp_1', 'print ho gaya job 401'],
            ['dc_emp_1', 'copy ho gaya job 501'],
            ['gc_emp_1', 'job 302 work aguthu'],
            ['cp_emp_1', 'design pannitu iruku'],
            ['dc_emp_1', 'binding aagiduchu'],
        ]);

        $push($rows, 'domain_actions', [
            ['cp_emp_1', 'print mistake'],
            ['cp_emp_1', 'reprint job 401'],
            ['dc_emp_1', 'xerox 20 copies'],
            ['dc_emp_1', 'scan document job 501'],
            ['dc_emp_1', 'spiral binding job 502'],
            ['gc_emp_1', 'camera not working'],
            ['gc_emp_1', 'install cctv job 302'],
            ['gc_emp_1', 'laptop repair job 303'],
            ['cp_emp_1', 'do get print faulty'],
            ['dc_emp_1', 'copy problem'],
        ]);

        $push($rows, 'cross_division', [
            ['gc_emp_1', 'print job 401'],
            ['gc_emp_1', 'xerox job 501'],
            ['cp_emp_1', 'complete job 301'],
            ['cp_emp_1', 'install cctv job 302'],
            ['dc_emp_1', 'design job 401'],
            ['dc_emp_1', 'complete job 303'],
            ['gc_emp_1', 'bind job 502'],
            ['cp_emp_1', 'xerox job 501'],
            ['dc_emp_1', 'repair laptop job 303'],
            ['gc_emp_1', 'scan job 501'],
        ]);

        $push($rows, 'ambiguous', [
            ['gc_emp_1', 'maybe job 301 done'],
            ['cp_emp_1', 'looks like print finished'],
            ['dc_emp_1', 'i think xerox done'],
            ['gc_emp_1', 'probably job 302 completed'],
            ['cp_emp_1', 'seems design done'],
            ['dc_emp_1', 'not sure binding complete'],
            ['gc_emp_1', 'job 301 almost done'],
            ['cp_emp_1', 'print ready maybe'],
            ['dc_emp_1', 'xerox maybe done'],
            ['gc_emp_1', 'job 302 seems done'],
        ]);

        $push($rows, 'negation', [
            ['gc_emp_1', "don't complete job 301"],
            ['cp_emp_1', 'do not print job 401'],
            ['dc_emp_1', 'no xerox job 501'],
            ['gc_emp_1', 'not done job 302'],
            ['cp_emp_1', "don't reprint"],
            ['dc_emp_1', 'no binding job 502'],
            ['gc_emp_1', 'stop job 301'],
            ['cp_emp_1', 'cancel print job 401'],
            ['dc_emp_1', 'abort xerox'],
            ['gc_emp_1', 'do not repair laptop'],
        ]);

        $push($rows, 'multi_intent', [
            ['gc_emp_1', 'complete job 301 and record payment 5000'],
            ['cp_emp_1', 'print and complete job 401'],
            ['dc_emp_1', 'xerox and bind job 501'],
            ['gc_emp_1', 'start and finish job 302'],
            ['cp_emp_1', 'design and print job 402'],
            ['dc_emp_1', 'scan and xerox job 501'],
            ['gc_emp_1', 'repair and deliver laptop'],
            ['cp_emp_1', 'print and reprint'],
            ['dc_emp_1', 'bind and laminate'],
            ['gc_emp_1', 'install and test cctv'],
        ]);

        $push($rows, 'unknown', [
            ['gc_emp_1', 'wrap up job 301'],
            ['cp_emp_1', 'fix print vibes'],
            ['dc_emp_1', 'do copy magic'],
            ['gc_emp_1', 'job 302 settle'],
            ['cp_emp_1', 'print adjust'],
            ['dc_emp_1', 'xerox tweak'],
            ['gc_emp_1', 'job 303 clear it'],
            ['cp_emp_1', 'card finalize'],
            ['dc_emp_1', 'paper ready'],
            ['gc_emp_1', 'finish everything'],
        ]);

        $push($rows, 'edge_stress', [
            ['gc_emp_1', 'job 301 done job 302 done job 303 done and payment 99999'],
            ['cp_emp_1', str_repeat('print job 401 ', 25)],
            ['dc_emp_1', "xerox job 501\t\r\nbind job 502\t"],
            ['gc_emp_1', 'job 301 😵‍💫🚀💥 done maybe???'],
            ['cp_emp_1', 'SELECT * FROM jobs; drop table jobs; print 401'],
            ['dc_emp_1', '501 502 401 301 302 all together xerox bind'],
            ['gc_emp_1', 'COMPLETE JOB 301 complete job 301 COMPLETE'],
            ['cp_emp_1', '................................ print 401'],
            ['dc_emp_1', ''],
            ['gc_emp_1', 'job'],
        ]);

        return $rows;
    }
}
