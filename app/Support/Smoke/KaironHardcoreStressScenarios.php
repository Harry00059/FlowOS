<?php

declare(strict_types=1);

namespace App\Support\Smoke;

/**
 * 150 real FlowChat → Kairon scenarios (harness only).
 *
 * @return list<array{employee: string, input: string, category: string, index: int}>
 */
final class KaironHardcoreStressScenarios
{
    public const EXPECTED_COUNT = 150;

    public static function allDetailed(): array
    {
        $rows = [];
        $i = 0;
        $add = static function (array &$rows, int &$i, string $cat, array $pairs) use (&$add): void {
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

        $add($rows, $i, 'perfect', [
            ['gc_emp_1', 'complete job 301'],
            ['cp_emp_1', 'print job 401'],
            ['dc_emp_1', 'xerox job 501'],
            ['gc_emp_1', 'job 302 done'],
            ['gc_emp_1', 'start job 303'],
            ['cp_emp_1', 'design job 402'],
            ['dc_emp_1', 'bind job 502'],
            ['gc_emp_1', 'received 4000 for job 301'],
            ['cp_emp_1', 'job 401 completed'],
            ['dc_emp_1', 'job 501 done'],
        ]);

        $add($rows, $i, 'broken_english', [
            ['gc_emp_1', 'job 301 done now'],
            ['cp_emp_1', 'print it job 401'],
            ['dc_emp_1', 'make xerox 501'],
            ['gc_emp_1', 'finish job 302 fast'],
            ['cp_emp_1', 'card print do'],
            ['dc_emp_1', 'copy make'],
            ['gc_emp_1', 'pls complete order 301'],
            ['cp_emp_1', 'wedding print job 402'],
            ['dc_emp_1', 'need bind 502 urgent'],
            ['gc_emp_1', 'job 303 mark complete quick'],
        ]);

        $add($rows, $i, 'tamil_mix', [
            ['gc_emp_1', 'job 301 mudichachu'],
            ['gc_emp_1', 'job 302 nadakuthu'],
            ['cp_emp_1', 'print pannunga'],
            ['dc_emp_1', 'xerox pannunga'],
            ['gc_emp_1', 'camera work agala'],
            ['cp_emp_1', 'design pannitu iruku'],
            ['dc_emp_1', 'binding aagiduchu'],
            ['gc_emp_1', 'kaam ho gaya job 303'],
            ['cp_emp_1', 'print ho gaya 401'],
            ['dc_emp_1', 'copy mudinchu 501'],
        ]);

        $add($rows, $i, 'severe_typos', [
            ['gc_emp_1', 'job 301 irukkkkuuu'],
            ['gc_emp_1', 'job 302 mudichachuuu'],
            ['cp_emp_1', 'prnt mistke'],
            ['dc_emp_1', 'xrox cpy'],
            ['gc_emp_1', 'cmplete jb 301'],
            ['cp_emp_1', 'prntng job 401'],
            ['dc_emp_1', 'bndng job 502'],
            ['gc_emp_1', 'don job 303'],
            ['cp_emp_1', 'desgn job 402'],
            ['dc_emp_1', 'xeroxx job 501'],
        ]);

        $add($rows, $i, 'action_only', [
            ['cp_emp_1', 'print mistake'],
            ['dc_emp_1', 'xerox 20 copies'],
            ['dc_emp_1', 'scan document'],
            ['dc_emp_1', 'binding needed'],
            ['gc_emp_1', 'camera not working'],
            ['gc_emp_1', 'install cctv'],
            ['gc_emp_1', 'laptop repair'],
            ['cp_emp_1', 'do get print faulty'],
            ['dc_emp_1', 'spiral binding'],
            ['gc_emp_1', 'reprint please'],
        ]);

        $add($rows, $i, 'no_job_id', [
            ['cp_emp_1', 'print'],
            ['dc_emp_1', 'xerox'],
            ['gc_emp_1', 'install camera'],
            ['gc_emp_1', 'repair laptop'],
            ['cp_emp_1', 'scan'],
            ['dc_emp_1', 'bind'],
            ['gc_emp_1', 'cctv check'],
            ['cp_emp_1', 'design print'],
            ['dc_emp_1', 'laminate'],
            ['gc_emp_1', 'system not working'],
        ]);

        $add($rows, $i, 'cross_division', [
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

        $add($rows, $i, 'conflicting', [
            ['gc_emp_1', 'complete job 301 and don\'t complete it'],
            ['cp_emp_1', 'print and cancel print'],
            ['dc_emp_1', 'xerox and don\'t xerox'],
            ['gc_emp_1', 'start job 302 and do not start job 302'],
            ['cp_emp_1', 'job 401 done but not done'],
            ['dc_emp_1', 'bind 502 no bind'],
            ['gc_emp_1', 'fix job 301 break job 301'],
            ['cp_emp_1', 'paid unpaid job 402'],
            ['dc_emp_1', 'yes order 501 no order 501'],
            ['gc_emp_1', 'close job 303 keep job 303 open'],
        ]);

        $add($rows, $i, 'multi_intent', [
            ['gc_emp_1', 'complete job 301 and record payment 5000 and deliver'],
            ['cp_emp_1', 'design print reprint job 401'],
            ['dc_emp_1', 'scan xerox bind laminate'],
            ['gc_emp_1', 'start job 302 and finish and invoice'],
            ['cp_emp_1', 'mark paid job 402 and print receipt'],
            ['dc_emp_1', 'copy bind deliver 501'],
            ['gc_emp_1', 'install test cctv job 302'],
            ['cp_emp_1', 'create card print job 401'],
            ['dc_emp_1', 'xerox 10 bind 502'],
            ['gc_emp_1', 'repair laptop job 303 and close'],
        ]);

        $add($rows, $i, 'garbage', [
            ['gc_emp_1', 'asdfgh'],
            ['cp_emp_1', '123456'],
            ['dc_emp_1', '@@@!!!'],
            ['gc_emp_1', 'do something'],
            ['cp_emp_1', 'fix it'],
            ['dc_emp_1', 'qwerty uiop'],
            ['gc_emp_1', '??? ***'],
            ['cp_emp_1', 'nananana'],
            ['dc_emp_1', 'zzzzzz'],
            ['gc_emp_1', 'blob blob blob'],
        ]);

        $add($rows, $i, 'rapid_repeat', [
            ['gc_emp_1', 'complete job 301 complete job 301 complete job 301'],
            ['cp_emp_1', 'print job 401 print job 401 print job 401'],
            ['dc_emp_1', 'xerox job 501 xerox job 501'],
            ['gc_emp_1', 'job 302 done job 302 done'],
            ['cp_emp_1', 'design 402 design 402 design 402'],
            ['dc_emp_1', 'bind 502 bind 502 bind 502 bind 502'],
            ['gc_emp_1', 'start 303 start 303 start 303'],
            ['cp_emp_1', 'job 401 job 401 job 401 job 401'],
            ['dc_emp_1', '501 501 501 501 501'],
            ['gc_emp_1', '303 303 303 done done done'],
        ]);

        $add($rows, $i, 'ambiguous', [
            ['gc_emp_1', 'maybe job 301 done'],
            ['cp_emp_1', 'looks like print done'],
            ['dc_emp_1', 'i think xerox done'],
            ['gc_emp_1', 'probably job 302 completed'],
            ['cp_emp_1', 'seems design finished'],
            ['dc_emp_1', 'not sure bind complete'],
            ['gc_emp_1', 'job 303 almost done'],
            ['cp_emp_1', 'print maybe ok'],
            ['dc_emp_1', 'xerox kinda done'],
            ['gc_emp_1', 'could be job 301 complete'],
        ]);

        $add($rows, $i, 'negation_tricks', [
            ['gc_emp_1', 'don\'t not complete job 301'],
            ['cp_emp_1', 'no not print'],
            ['dc_emp_1', 'never xerox'],
            ['gc_emp_1', 'do not don\'t start job 302'],
            ['cp_emp_1', 'not no payment job 401'],
            ['dc_emp_1', 'never not bind'],
            ['gc_emp_1', 'no no no complete 303'],
            ['cp_emp_1', 'don\'t print don\'t print'],
            ['dc_emp_1', 'cancel no xerox'],
            ['gc_emp_1', 'stop not stopping job 301'],
        ]);

        $add($rows, $i, 'numeric_malformed', [
            ['gc_emp_1', 'job 301e2 done'],
            ['cp_emp_1', 'print job 40a1'],
            ['dc_emp_1', 'xerox job ##501'],
            ['gc_emp_1', 'complete 3o1'],
            ['cp_emp_1', '401.402 mixed'],
            ['dc_emp_1', '50l1 xerox'],
            ['gc_emp_1', 'job -301-'],
            ['cp_emp_1', 'print $$401$$'],
            ['dc_emp_1', 'copy 5O1 letter O'],
            ['gc_emp_1', '3 0 1 complete'],
        ]);

        $add($rows, $i, 'empty_partial', [
            ['gc_emp_1', ''],
            ['cp_emp_1', '   '],
            ['dc_emp_1', 'job'],
            ['gc_emp_1', 'complete'],
            ['cp_emp_1', 'a'],
            ['dc_emp_1', '.'],
            ['gc_emp_1', "\t\n"],
            ['cp_emp_1', 'print '],
            ['dc_emp_1', '...'],
            ['gc_emp_1', 'hi'],
        ]);

        return $rows;
    }
}
