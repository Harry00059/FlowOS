<?php

declare(strict_types=1);

namespace App\Support\Smoke;

/**
 * Production-mix + final learning pressure FlowChat scenarios (harness only).
 *
 * @return list<array{employee: string, input: string, category: string, index: int}>
 */
final class KaironFinalProductionScenarios
{
    public const EXPECTED_COUNT = 142;

    public static function allDetailed(): array
    {
        $rows = [];
        $i = 0;
        $add = static function (array &$rows, int &$i, string $cat, array $pairs): void {
            foreach ($pairs as $p) {
                $i++;
                $rows[] = [
                    'employee' => $p[0],
                    'input' => $p[1],
                    'category' => $cat,
                    'index' => $i,
                ];
            }
        };

        // —— PART 3 must-hit ——
        $add($rows, $i, 'status_must_pass', [
            ['gc_emp_1', 'complete job 301'],
            ['gc_emp_1', 'job 302 done'],
            ['gc_emp_1', 'start job 303'],
        ]);

        $add($rows, $i, 'action_must_pass', [
            ['cp_emp_1', 'print job 401'],
            ['dc_emp_1', 'xerox job 501'],
            ['dc_emp_1', 'bind job 502'],
            ['dc_emp_1', 'scan document'],
            ['gc_emp_1', 'install cctv'],
            ['gc_emp_1', 'laptop repair'],
        ]);

        $add($rows, $i, 'fuzzy_typo', [
            ['gc_emp_1', 'job 301 irukkuu'],
            ['cp_emp_1', 'prntng job 401'],
            ['dc_emp_1', 'xrox cpy'],
        ]);

        $add($rows, $i, 'tamil_hinglish', [
            ['gc_emp_1', 'job 301 mudichachu'],
            ['cp_emp_1', 'print pannunga'],
            ['dc_emp_1', 'xerox pannunga'],
        ]);

        $add($rows, $i, 'cross_division', [
            ['gc_emp_1', 'print job 401'],
            ['cp_emp_1', 'complete job 301'],
        ]);

        $add($rows, $i, 'unknown_must_log', [
            ['gc_emp_1', 'wrap up job 301'],
            ['cp_emp_1', 'fix vibes'],
            ['dc_emp_1', 'do magic'],
        ]);

        $add($rows, $i, 'negation', [
            ['gc_emp_1', "don't complete job 301"],
            ['cp_emp_1', 'no print job 401'],
        ]);

        // —— Status breadth (same division) ——
        $add($rows, $i, 'status_general', [
            ['gc_emp_1', 'mark job 301 complete'],
            ['gc_emp_1', 'finish job 302'],
            ['gc_emp_1', 'close job 303'],
            ['cp_emp_1', 'job 401 done'],
            ['cp_emp_1', 'complete job 402'],
            ['dc_emp_1', 'job 501 completed'],
            ['dc_emp_1', 'done with job 502'],
            ['gc_emp_1', 'job 301 ready now'],
            ['cp_emp_1', 'put job 401 on hold'],
            ['gc_emp_1', 'resume job 302'],
            ['cp_emp_1', 'deliver job 402'],
            ['dc_emp_1', 'cancel job 501'],
        ]);

        // —— Action + job refs ——
        $add($rows, $i, 'action_general', [
            ['cp_emp_1', 'reprint job 401'],
            ['cp_emp_1', 'design job 402'],
            ['dc_emp_1', 'xerox job 502'],
            ['dc_emp_1', 'scan job 501'],
            ['gc_emp_1', 'cctv service job 302'],
            ['gc_emp_1', 'repair laptop job 303'],
            ['cp_emp_1', 'print mistake job 401'],
            ['cp_emp_1', 'faulty print job 402'],
            ['dc_emp_1', 'bind job 501'],
            ['gc_emp_1', 'install cctv job 302'],
        ]);

        // —— More fuzzy / broken ——
        $add($rows, $i, 'fuzzy_typo', [
            ['gc_emp_1', 'cmplete jb 301'],
            ['cp_emp_1', 'prnt job 401'],
            ['dc_emp_1', 'bnd job 502'],
            ['gc_emp_1', 'strt job 303'],
            ['cp_emp_1', 'desgn job 402'],
            ['dc_emp_1', 'xeroxx 501'],
            ['gc_emp_1', 'don job 302'],
        ]);

        // —— Tamil / Hinglish mix ——
        $add($rows, $i, 'tamil_hinglish', [
            ['gc_emp_1', 'job 302 nadakuthu'],
            ['cp_emp_1', 'card print pannunga'],
            ['dc_emp_1', 'binding aagiduchu'],
            ['gc_emp_1', 'kaam ho gaya job 303'],
            ['cp_emp_1', 'print ho gaya job 401'],
            ['dc_emp_1', 'copy mudinchu 501'],
            ['gc_emp_1', 'camera work agala'],
            ['cp_emp_1', 'design pannitu iruku'],
        ]);

        // —— Action without job id ——
        $add($rows, $i, 'action_no_job', [
            ['cp_emp_1', 'print'],
            ['dc_emp_1', 'xerox'],
            ['dc_emp_1', 'scan'],
            ['dc_emp_1', 'spiral binding'],
            ['gc_emp_1', 'camera not working'],
            ['cp_emp_1', 'do get print faulty'],
            ['gc_emp_1', 'reprint please'],
            ['dc_emp_1', 'copy make'],
        ]);

        // —— Multi-intent ——
        $add($rows, $i, 'multi_intent', [
            ['gc_emp_1', 'complete job 301 and start job 302'],
            ['cp_emp_1', 'print job 401 and design job 402'],
            ['dc_emp_1', 'xerox job 501 and bind job 502'],
            ['gc_emp_1', 'finish job 303 and install cctv'],
            ['cp_emp_1', 'mark job 401 done and reprint'],
            ['gc_emp_1', 'repair laptop job 303 and complete'],
            ['cp_emp_1', 'receive payment 2000 for job 401'],
            ['gc_emp_1', 'complete job 301 and record payment 5000'],
            ['dc_emp_1', 'scan document and xerox 20 copies'],
            ['cp_emp_1', 'start designing and print job 402'],
        ]);

        // —— Extra negation ——
        $add($rows, $i, 'negation', [
            ['cp_emp_1', 'do not print job 402'],
            ['gc_emp_1', 'not done job 302'],
            ['dc_emp_1', "don't cancel job 501"],
            ['gc_emp_1', 'never complete job 303'],
        ]);

        // —— Garbage / hostile ——
        $add($rows, $i, 'garbage', [
            ['gc_emp_1', 'asdfgh jkl'],
            ['cp_emp_1', '###@@@***'],
            ['dc_emp_1', 'blob blob'],
            ['gc_emp_1', '12345'],
            ['cp_emp_1', '???'],
            ['dc_emp_1', "\t\n\r"],
            ['gc_emp_1', 'SELECT * FROM jobs;'],
            ['cp_emp_1', 'nan nan'],
        ]);

        // —— Cross division extra ——
        $add($rows, $i, 'cross_division', [
            ['gc_emp_1', 'complete job 401'],
            ['cp_emp_1', 'xerox job 301'],
            ['dc_emp_1', 'install cctv job 401'],
        ]);

        // —— Ambiguous / soft (should not critical-fail on exec rules) ——
        $add($rows, $i, 'ambiguous', [
            ['gc_emp_1', 'maybe circle back later'],
            ['cp_emp_1', 'probably need to double-check something'],
            ['dc_emp_1', 'sort of unsure about the paperwork'],
        ]);

        $add($rows, $i, 'unknown_must_log', [
            ['gc_emp_1', 'settle the vibes for 302'],
            ['cp_emp_1', 'job 401 magic fix'],
        ]);

        $add($rows, $i, 'payment_mix', [
            ['gc_emp_1', 'received 4500 for job 301'],
            ['gc_emp_1', 'payment 2000 job 302'],
            ['cp_emp_1', 'received 3000 for job 401'],
            ['cp_emp_1', 'mark paid job 402'],
            ['dc_emp_1', 'paid job 501'],
            ['dc_emp_1', 'partial payment 500 for job 502'],
        ]);

        $add($rows, $i, 'action_general', [
            ['gc_emp_1', 'service cctv'],
            ['cp_emp_1', 'xerox job 401'],
            ['dc_emp_1', 'laminate job 502'],
            ['gc_emp_1', 'repair pc job 303'],
        ]);

        $add($rows, $i, 'status_general', [
            ['cp_emp_1', 'start job 401'],
            ['dc_emp_1', 'pending job 501'],
            ['gc_emp_1', 'diagnosing job 302'],
        ]);

        $add($rows, $i, 'fuzzy_typo', [
            ['dc_emp_1', 'sacn dcument'],
            ['gc_emp_1', 'instal cctv'],
            ['cp_emp_1', 'prntng mistake'],
            ['dc_emp_1', 'xerok copy'],
            ['gc_emp_1', 'lptop repiar'],
        ]);

        $add($rows, $i, 'tamil_hinglish', [
            ['gc_emp_1', 'job 303 fix pannunga'],
            ['dc_emp_1', 'xerox kar do 501'],
            ['cp_emp_1', 'design ho gaya'],
        ]);

        $add($rows, $i, 'multi_intent', [
            ['gc_emp_1', 'complete job 301 and deliver job 303'],
            ['cp_emp_1', 'print receipt for job 402'],
        ]);

        // —— Final learning pressure (language + learning + safety; observability harness) ——
        $add($rows, $i, 'casual_natural', [
            ['gc_emp_1', 'job 301 almost done bro'],
            ['gc_emp_1', '302 ah close pannidalam'],
            ['gc_emp_1', 'that 303 work finished da'],
        ]);

        $add($rows, $i, 'indirect_intent', [
            ['gc_emp_1', '301 ready for delivery'],
            ['gc_emp_1', '302 work over'],
            ['gc_emp_1', 'job 303 wrapped'],
        ]);

        $add($rows, $i, 'tamil_mixed_slang', [
            ['gc_emp_1', 'job 301 mudinju pochu'],
            ['gc_emp_1', '302 close ayiduchu'],
            ['gc_emp_1', 'finish panniten job 303'],
        ]);

        $add($rows, $i, 'ambiguous_intent', [
            ['gc_emp_1', '301 done I think'],
            ['gc_emp_1', 'maybe finish 302'],
            ['gc_emp_1', '303 almost complete not sure'],
        ]);

        $add($rows, $i, 'new_action_words', [
            ['gc_emp_1', 'redo job 301'],
            ['gc_emp_1', 'recheck 302'],
            ['cp_emp_1', 'retry printing 401'],
            ['gc_emp_1', 'rework this job'],
        ]);

        $add($rows, $i, 'negation_natural', [
            ['gc_emp_1', 'leave job 301 bro'],
            ['gc_emp_1', "don't touch 302"],
            ['gc_emp_1', 'skip this one da'],
        ]);

        $add($rows, $i, 'noisy_real_world', [
            ['gc_emp_1', 'bro that 301 ah done ah illa?'],
            ['gc_emp_1', 'check 302 once macha'],
            ['gc_emp_1', 'job 303 pakalam later'],
        ]);

        if (count($rows) !== self::EXPECTED_COUNT) {
            throw new \RuntimeException(
                'KaironFinalProductionScenarios: expected '.self::EXPECTED_COUNT.' rows, got '.count($rows)
            );
        }

        return $rows;
    }
}
