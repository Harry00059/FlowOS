<?php

declare(strict_types=1);

namespace App\Services\FlowCrew\FlowAegis\Detectors;

/**
 * Shared pre/post-IONA structural comparison for drift detectors.
 */
final class DriftMetrics
{
    /**
     * @param  array<string, mixed>  $pre
     * @param  array<string, mixed>  $post
     */
    public static function computeDriftRatio(array $pre, array $post): float
    {
        $keys = ['normalized_action', 'normalized_status', 'status'];
        $comparisons = 0;
        $mismatches = 0;

        foreach ($keys as $key) {
            if (! array_key_exists($key, $pre) && ! array_key_exists($key, $post)) {
                continue;
            }
            $comparisons++;
            $pv = isset($pre[$key]) ? mb_strtolower(trim((string) $pre[$key])) : '';
            $nx = isset($post[$key]) ? mb_strtolower(trim((string) $post[$key])) : '';
            if ($pv !== $nx && ($pv !== '' || $nx !== '')) {
                $mismatches++;
            }
        }

        $preEnt = isset($pre['entities']) && is_array($pre['entities']) ? $pre['entities'] : [];
        $postEnt = isset($post['entities']) && is_array($post['entities']) ? $post['entities'] : [];
        foreach (['job_id', 'order_id', 'invoice_id'] as $ek) {
            if (! array_key_exists($ek, $preEnt) && ! array_key_exists($ek, $postEnt)) {
                continue;
            }
            $comparisons++;
            $pv = isset($preEnt[$ek]) ? trim((string) $preEnt[$ek]) : '';
            $nx = isset($postEnt[$ek]) ? trim((string) $postEnt[$ek]) : '';
            if ($pv !== $nx && ($pv !== '' || $nx !== '')) {
                $mismatches++;
            }
        }

        if ($comparisons === 0) {
            return 0.0;
        }

        return min(1.0, $mismatches / $comparisons);
    }
}
