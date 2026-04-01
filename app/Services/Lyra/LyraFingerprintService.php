<?php

declare(strict_types=1);

namespace App\Services\Lyra;

use App\Models\LyraEvent;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Behavioral fingerprinting from execution failures using indexed columns + outputs_small only.
 */
final class LyraFingerprintService
{
    private const MAX_ROWS = 4000;

    /**
     * @return array{
     *   top: list<array{key: string, count: int, share: float}>,
     *   total: int,
     *   reason: string
     * }
     */
    public function failuresByUser(Carbon $since): array
    {
        $driver = DB::getDriverName();
        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            $rows = DB::select(
                <<<'SQL'
                    SELECT bucket, COUNT(*) AS c FROM (
                        SELECT COALESCE(
                            NULLIF(JSON_UNQUOTE(JSON_EXTRACT(outputs_small, '$.user_id')), ''),
                            NULLIF(CAST(actor_id AS CHAR), '')
                        ) AS bucket
                        FROM lyra_events
                        WHERE created_at >= ?
                          AND event_type = ?
                          AND execution_status = 'failed'
                          AND outputs_small IS NOT NULL
                        LIMIT ?
                    ) t
                    WHERE bucket IS NOT NULL AND bucket != ''
                    GROUP BY bucket
                    ORDER BY c DESC
                    LIMIT 15
                SQL
                ,
                [$since, LyraEventType::EXECUTION_EVENT, self::MAX_ROWS],
            );
        } else {
            $rows = $this->aggregateFailuresBucketPhp(
                $since,
                static function (LyraEvent $e): string {
                    $small = is_array($e->outputs_small) ? $e->outputs_small : [];
                    $u = $small['user_id'] ?? null;

                    return $u !== null && (string) $u !== '' ? (string) $u : (string) ($e->actor_id ?? '');
                },
            );
        }

        return $this->normalizeTop($rows, 'Failures grouped by employee identifier present in outputs_small or actor_id fallback.');
    }

    /**
     * @return array{
     *   top: list<array{key: string, count: int, share: float}>,
     *   total: int,
     *   reason: string
     * }
     */
    public function failuresByJob(Carbon $since): array
    {
        $driver = DB::getDriverName();
        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            $rows = DB::select(
                <<<'SQL'
                    SELECT bucket, COUNT(*) AS c FROM (
                        SELECT COALESCE(
                            NULLIF(JSON_UNQUOTE(JSON_EXTRACT(outputs_small, '$.job_id')), ''),
                            NULLIF(CAST(entity_id AS CHAR), '')
                        ) AS bucket
                        FROM lyra_events
                        WHERE created_at >= ?
                          AND event_type = ?
                          AND execution_status = 'failed'
                          AND outputs_small IS NOT NULL
                        LIMIT ?
                    ) t
                    WHERE bucket IS NOT NULL AND bucket != '0'
                    GROUP BY bucket
                    ORDER BY c DESC
                    LIMIT 15
                SQL
                ,
                [$since, LyraEventType::EXECUTION_EVENT, self::MAX_ROWS],
            );
        } else {
            $rows = $this->aggregateFailuresBucketPhp(
                $since,
                static function (LyraEvent $e): string {
                    $small = is_array($e->outputs_small) ? $e->outputs_small : [];
                    $j = $small['job_id'] ?? null;
                    if ($j !== null && (int) $j > 0) {
                        return (string) $j;
                    }
                    $ent = (string) ($e->entity ?? '');
                    if (str_contains(strtolower($ent), 'job') && (int) ($e->entity_id ?? 0) > 0) {
                        return (string) $e->entity_id;
                    }

                    return '';
                },
            );
        }

        return $this->normalizeTop($rows, 'Failures grouped by job id from outputs_small.job_id or job-related entity rows.');
    }

    /**
     * @return array{
     *   top: list<array{key: string, count: int, share: float}>,
     *   total: int,
     *   reason: string
     * }
     */
    public function failuresByIntent(Carbon $since): array
    {
        $driver = DB::getDriverName();
        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            $rows = DB::select(
                <<<'SQL'
                    SELECT bucket, COUNT(*) AS c FROM (
                        SELECT COALESCE(
                            NULLIF(JSON_UNQUOTE(JSON_EXTRACT(outputs_small, '$.intent')), ''),
                            NULLIF(intent, '')
                        ) AS bucket
                        FROM lyra_events
                        WHERE created_at >= ?
                          AND event_type = ?
                          AND execution_status = 'failed'
                          AND outputs_small IS NOT NULL
                        LIMIT ?
                    ) t
                    WHERE bucket IS NOT NULL AND bucket != ''
                    GROUP BY bucket
                    ORDER BY c DESC
                    LIMIT 15
                SQL
                ,
                [$since, LyraEventType::EXECUTION_EVENT, self::MAX_ROWS],
            );
        } else {
            $rows = $this->aggregateFailuresBucketPhp(
                $since,
                static function (LyraEvent $e): string {
                    $small = is_array($e->outputs_small) ? $e->outputs_small : [];
                    $intent = (string) ($small['intent'] ?? '');
                    if ($intent !== '') {
                        return $intent;
                    }

                    return (string) ($e->intent ?? '');
                },
            );
        }

        return $this->normalizeTop($rows, 'Failures grouped by intent from outputs_small first, then row intent.');
    }

    /**
     * @param  callable(LyraEvent): string  $bucketFn
     * @return list<object{c: int, bucket: string}>
     */
    private function aggregateFailuresBucketPhp(Carbon $since, callable $bucketFn): array
    {
        $counts = [];
        LyraEvent::query()
            ->where('created_at', '>=', $since)
            ->where('event_type', LyraEventType::EXECUTION_EVENT)
            ->where('execution_status', 'failed')
            ->whereNotNull('outputs_small')
            ->orderByDesc('created_at')
            ->limit(self::MAX_ROWS)
            ->each(function (LyraEvent $e) use (&$counts, $bucketFn): void {
                $b = trim($bucketFn($e));
                if ($b === '' || $b === '0') {
                    return;
                }
                $counts[$b] = ($counts[$b] ?? 0) + 1;
            });

        $total = array_sum($counts);
        arsort($counts);
        $out = [];
        foreach (array_slice($counts, 0, 15, true) as $bucket => $c) {
            $out[] = (object) ['bucket' => (string) $bucket, 'c' => (int) $c];
        }

        return $out;
    }

    /**
     * @param  list<object|\stdClass>  $rows  each with bucket & c
     * @return array{top: list<array{key: string, count: int, share: float}>, total: int, reason: string}
     */
    private function normalizeTop(array $rows, string $reason): array
    {
        $top = [];
        $total = 0;
        foreach ($rows as $r) {
            $c = (int) ($r->c ?? 0);
            $total += $c;
            $top[] = [
                'key' => (string) ($r->bucket ?? ''),
                'count' => $c,
                'share' => 0.0,
            ];
        }
        if ($total > 0) {
            foreach ($top as &$t) {
                $t['share'] = round($t['count'] / $total, 4);
            }
            unset($t);
        }

        return ['top' => $top, 'total' => $total, 'reason' => $reason];
    }
}
