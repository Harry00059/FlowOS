<?php

declare(strict_types=1);

namespace App\Services\Kairon;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * DB-atomic idempotency: insert pending wins; duplicate key checks status.
 */
final class KaironIdempotencyService
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_FAILED = 'failed';

    /**
     * @return 'proceed'|'duplicate_block'|'inflight_block'|'retry_proceed'
     */
    public function begin(string $key): string
    {
        if (! Schema::hasTable('kairon_idempotency')) {
            return 'proceed';
        }

        $now = now();

        try {
            DB::table('kairon_idempotency')->insert([
                'key' => $key,
                'status' => self::STATUS_PENDING,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            return 'proceed';
        } catch (QueryException) {
            $row = DB::table('kairon_idempotency')->where('key', $key)->first();
            if ($row === null) {
                return 'proceed';
            }

            $status = (string) ($row->status ?? '');

            return match ($status) {
                self::STATUS_COMPLETED => 'duplicate_block',
                self::STATUS_PENDING => 'inflight_block',
                self::STATUS_FAILED => $this->resetFailedToPending($key) ? 'proceed' : 'inflight_block',
                default => 'inflight_block',
            };
        }
    }

    /**
     * When the gate blocks or validation fails before mutation, release the pending row so the key can be reused.
     */
    public function releasePendingToFailed(string $key): void
    {
        if (! Schema::hasTable('kairon_idempotency')) {
            return;
        }

        DB::table('kairon_idempotency')->where('key', $key)->where('status', self::STATUS_PENDING)->update([
            'status' => self::STATUS_FAILED,
            'updated_at' => now(),
        ]);
    }

    public function markCompleted(string $key): void
    {
        if (! Schema::hasTable('kairon_idempotency')) {
            return;
        }

        DB::table('kairon_idempotency')->where('key', $key)->update([
            'status' => self::STATUS_COMPLETED,
            'updated_at' => now(),
        ]);
    }

    public function markFailed(string $key): void
    {
        if (! Schema::hasTable('kairon_idempotency')) {
            return;
        }

        DB::table('kairon_idempotency')->where('key', $key)->update([
            'status' => self::STATUS_FAILED,
            'updated_at' => now(),
        ]);
    }

    /**
     * Reset failed → pending for retry (atomic update).
     */
    public function resetFailedToPending(string $key): bool
    {
        if (! Schema::hasTable('kairon_idempotency')) {
            return true;
        }

        $affected = DB::table('kairon_idempotency')
            ->where('key', $key)
            ->where('status', self::STATUS_FAILED)
            ->update([
                'status' => self::STATUS_PENDING,
                'updated_at' => now(),
            ]);

        return $affected > 0;
    }
}
