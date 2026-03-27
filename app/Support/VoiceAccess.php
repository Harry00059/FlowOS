<?php

namespace App\Support;

use App\Models\Employee;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Voice access gate — 30-day tenure + discipline (legacy can_use_voice).
 * Employees get Voice on Add Job only after tenure + N jobs + M customers in the rolling window.
 * Admin override: employees.voice_access_override = 1
 */
final class VoiceAccess
{
    public static function forUser(?Employee $user): bool
    {
        if ($user === null) {
            return false;
        }

        return self::forEmployeeId((int) $user->id, (string) $user->role);
    }

    public static function forEmployeeId(int $employeeId, string $role): bool
    {
        if (strtolower(trim($role)) !== 'employee') {
            return false;
        }
        if ($employeeId <= 0) {
            return false;
        }
        if (! Schema::hasTable('employees')) {
            return false;
        }

        $row = DB::table('employees')->where('id', $employeeId)->first(['voice_access_override', 'created_at']);
        if ($row === null) {
            return false;
        }

        $override = (int) ($row->voice_access_override ?? 0);
        if ($override !== 0) {
            return true;
        }

        $createdRaw = $row->created_at ?? null;
        if ($createdRaw === null || $createdRaw === '') {
            return false;
        }

        $created = Carbon::parse($createdRaw)->startOfDay();
        $tenureDays = max(1, (int) config('voice.tenure_days', 30));
        if ($created->diffInDays(now()->startOfDay()) < $tenureDays) {
            return false;
        }

        $windowDays = max(1, (int) config('voice.activity_window_days', 30));
        $since = now()->subDays($windowDays)->startOfDay();

        $minJobs = max(0, (int) config('voice.min_jobs_in_window', 10));
        $minCustomers = max(0, (int) config('voice.min_customers_in_window', 10));

        $jobsCount = self::countDistinctJobsInWindow($employeeId, $since);
        $custCount = self::countCustomersInWindow($employeeId, $since);

        return $jobsCount >= $minJobs && $custCount >= $minCustomers;
    }

    private static function countDistinctJobsInWindow(int $employeeId, Carbon $since): int
    {
        if (! Schema::hasTable('jobs') || ! Schema::hasColumn('jobs', 'created_at')) {
            return 0;
        }

        $hasCreatedBy = Schema::hasColumn('jobs', 'created_by');
        $hasAssigned = Schema::hasColumn('jobs', 'assigned_to');
        if (! $hasCreatedBy && ! $hasAssigned) {
            return 0;
        }

        $q = DB::table('jobs')->where('created_at', '>=', $since->toDateTimeString());

        $q->where(function ($inner) use ($employeeId, $hasCreatedBy, $hasAssigned): void {
            if ($hasCreatedBy && $hasAssigned) {
                $inner->where('created_by', $employeeId)->orWhere('assigned_to', $employeeId);
            } elseif ($hasCreatedBy) {
                $inner->where('created_by', $employeeId);
            } else {
                $inner->where('assigned_to', $employeeId);
            }
        });

        return (int) $q->count();
    }

    private static function countCustomersInWindow(int $employeeId, Carbon $since): int
    {
        if (! Schema::hasTable('customers') || ! Schema::hasColumn('customers', 'created_at')) {
            return 0;
        }
        if (! Schema::hasColumn('customers', 'created_by')) {
            return 0;
        }

        return (int) DB::table('customers')
            ->where('created_by', $employeeId)
            ->where('created_at', '>=', $since->toDateTimeString())
            ->count();
    }
}
