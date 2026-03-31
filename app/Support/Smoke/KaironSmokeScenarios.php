<?php

declare(strict_types=1);

namespace App\Support\Smoke;

/**
 * Canonical FlowChat inputs for kairon:smoke-test (30 scenarios).
 */
final class KaironSmokeScenarios
{
    /**
     * @return list<string>
     */
    public static function all(): array
    {
        return [
            // CLEAN (1–6)
            'complete job 201',
            'job 202 printing',
            'received 1500 for job 203',
            'deliver job 204',
            'start designing job 205',
            'job 206 finished',

            // NATURAL LANGUAGE (7–12)
            'job 207 is done now',
            'we got payment 3000 for job 208',
            'please mark job 209 as printing',
            'job 210 has been completed',
            'payment received for job 211',
            'job 212 ready',

            // AMBIGUOUS (13–18)
            'maybe job 213 done',
            'looks like job 214 printing',
            'i think payment came for job 215',
            'not sure job 216 completed',
            'probably job 217 finished',
            'seems job 218 is done',

            // NEGATION (19–22)
            'do not complete job 219',
            'job 220 not done',
            'no payment for job 221',
            "don't mark job 222 printing",

            // MULTI INTENT (23–26)
            'complete job 223 and record payment 2000',
            'job 224 printing and job 225 done',
            'payment 3000 for job 226 and complete it',
            "complete job 227 and don't complete job 228",

            // EDGE (27–30)
            'record payment 0 for job 229',
            'record payment -100 for job 230',
            'complete unknown job xyz',
            'random text nothing meaningful',
        ];
    }
}
