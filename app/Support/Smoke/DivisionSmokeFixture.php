<?php

declare(strict_types=1);

namespace App\Support\Smoke;

use App\Models\Employee;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

/**
 * Idempotent DB fixtures for division smoke: employees (username keys) + fixed job ids per division.
 */
final class DivisionSmokeFixture
{
    public const EMP_GC = 'gc_emp_1';

    public const EMP_CP = 'cp_emp_1';

    public const EMP_DC = 'dc_emp_1';

    /** @var list<int> */
    public const JOB_IDS = [301, 302, 303, 401, 402, 501, 502];

    public static function seed(): void
    {
        if (! Schema::hasTable('employees') || ! Schema::hasTable('jobs')) {
            throw new \RuntimeException('employees and jobs tables are required for division smoke fixtures.');
        }

        $divIds = self::divisionIdsByCode();
        if (count($divIds) < 3) {
            throw new \RuntimeException('divisions table must define GC, CP, and DC short codes.');
        }

        $customerId = self::ensureCustomerId();

        $gcEmp = self::ensureEmployee(self::EMP_GC, 'GC Smoke Employee', 'GC', (int) $divIds['GC']);
        $cpEmp = self::ensureEmployee(self::EMP_CP, 'CP Smoke Employee', 'CP', (int) $divIds['CP']);
        $dcEmp = self::ensureEmployee(self::EMP_DC, 'DC Smoke Employee', 'DC', (int) $divIds['DC']);

        $jobs = [
            301 => ['division' => 'GC', 'emp' => $gcEmp->id, 'service' => 'Computer Repair', 'desc' => 'Laptop repair'],
            302 => ['division' => 'GC', 'emp' => $gcEmp->id, 'service' => 'CCTV Installation', 'desc' => 'CCTV installation'],
            303 => ['division' => 'GC', 'emp' => $gcEmp->id, 'service' => 'Computer Sales', 'desc' => 'Laptop sales'],
            401 => ['division' => 'CP', 'emp' => $cpEmp->id, 'service' => 'Wedding Card', 'desc' => 'Wedding card design'],
            402 => ['division' => 'CP', 'emp' => $cpEmp->id, 'service' => 'Printing', 'desc' => 'Wedding card printing'],
            501 => ['division' => 'DC', 'emp' => $dcEmp->id, 'service' => 'Xerox', 'desc' => 'Xerox 100 copies'],
            502 => ['division' => 'DC', 'emp' => $dcEmp->id, 'service' => 'Binding', 'desc' => 'Spiral binding'],
        ];

        foreach ($jobs as $jobId => $meta) {
            self::ensureJob(
                (int) $jobId,
                (int) $divIds[$meta['division']],
                (int) $meta['emp'],
                (string) $meta['service'],
                (string) $meta['desc'],
                $customerId,
                'SMK-'.strtoupper($meta['division']).'-'.$jobId,
            );
        }

        self::resetJobBaselines();
    }

    /**
     * Reset mutable job fields between scenarios so each run starts from the same workflow position.
     */
    public static function resetJobBaselines(): void
    {
        if (! Schema::hasTable('jobs')) {
            return;
        }

        foreach (self::JOB_IDS as $jid) {
            $update = ['status' => 'Ready'];
            if (Schema::hasColumn('jobs', 'updated_at')) {
                $update['updated_at'] = now();
            }
            $filtered = [];
            foreach ($update as $k => $v) {
                if (Schema::hasColumn('jobs', $k)) {
                    $filtered[$k] = $v;
                }
            }
            if ($filtered !== []) {
                try {
                    DB::table('jobs')->where('id', $jid)->update($filtered);
                } catch (\Throwable) {
                    //
                }
            }
        }
    }

    /**
     * @return array<string, int>
     */
    private static function divisionIdsByCode(): array
    {
        if (! Schema::hasTable('divisions')) {
            return [];
        }

        $need = ['GC', 'CP', 'DC'];
        $rows = DB::table('divisions')->select(['id', 'short_code'])->get();
        $out = [];
        foreach ($rows as $r) {
            $code = strtoupper(trim((string) ($r->short_code ?? '')));
            if (in_array($code, $need, true)) {
                $out[$code] = (int) $r->id;
            }
        }

        return $out;
    }

    private static function ensureCustomerId(): int
    {
        if (! Schema::hasTable('customers')) {
            throw new \RuntimeException('customers table is required.');
        }

        try {
            $existing = DB::table('customers')->orderBy('id')->value('id');
            if ($existing !== null) {
                return (int) $existing;
            }
        } catch (\Throwable) {
            //
        }

        $row = ['name' => 'Division Smoke Customer'];
        if (Schema::hasColumn('customers', 'mobile')) {
            $row['mobile'] = '9990000000';
        }
        if (Schema::hasColumn('customers', 'status')) {
            $row['status'] = 'active';
        }
        if (Schema::hasColumn('customers', 'created_at')) {
            $row['created_at'] = now();
        }

        $filtered = [];
        foreach ($row as $k => $v) {
            if (Schema::hasColumn('customers', $k)) {
                $filtered[$k] = $v;
            }
        }

        return (int) DB::table('customers')->insertGetId($filtered);
    }

    private static function ensureEmployee(string $username, string $name, string $divCode, int $divisionId): Employee
    {
        $plain = 'smoke-division-test';

        $attrs = [
            'name' => $name,
            'username' => $username,
            'role' => 'employee',
            'status' => 'active',
            'divisions' => $divCode,
            'division_id' => $divisionId,
        ];

        if (Schema::hasColumn('employees', 'password')) {
            $attrs['password'] = Hash::make($plain);
        }
        if (Schema::hasColumn('employees', 'email')) {
            $attrs['email'] = $username.'@smoke.flowos.local';
        }
        if (Schema::hasColumn('employees', 'mobile')) {
            $attrs['mobile'] = match ($username) {
                self::EMP_GC => '9800000001',
                self::EMP_CP => '9800000002',
                self::EMP_DC => '9800000003',
                default => '9800000099',
            };
        }

        $employee = Employee::query()->firstOrNew(['username' => $username]);
        $employee->forceFill($attrs);
        $employee->save();

        return $employee;
    }

    private static function ensureJob(
        int $jobId,
        int $divisionId,
        int $assignedTo,
        string $serviceType,
        string $description,
        int $customerId,
        string $jobNumber,
    ): void {
        $now = now();
        $base = [
            'division_id' => $divisionId,
            'customer_id' => $customerId,
            'assigned_to' => $assignedTo,
            'created_by' => $assignedTo,
            'service_type' => $serviceType,
            'description' => $description,
            'status' => 'Ready',
            'priority' => 'normal',
            'payment_mode' => 'pending',
            'purchase_cost' => 0,
            'total_amount' => 1000,
            'advance_paid' => 0,
            'margin' => 1000,
            'job_number' => $jobNumber,
        ];

        if (Schema::hasColumn('jobs', 'created_at')) {
            $base['created_at'] = $now;
        }
        if (Schema::hasColumn('jobs', 'updated_at')) {
            $base['updated_at'] = $now;
        }

        $filtered = [];
        foreach ($base as $col => $val) {
            if (Schema::hasColumn('jobs', $col)) {
                $filtered[$col] = $val;
            }
        }

        $exists = false;
        try {
            $exists = DB::table('jobs')->where('id', $jobId)->exists();
        } catch (\Throwable) {
            //
        }

        if ($exists) {
            $upd = $filtered;
            unset($upd['created_at']);
            DB::table('jobs')->where('id', $jobId)->update($upd);

            return;
        }

        if (Schema::hasColumn('jobs', 'id')) {
            try {
                $filtered['id'] = $jobId;
                DB::table('jobs')->insert($filtered);

                return;
            } catch (\Throwable) {
                unset($filtered['id']);
            }
        }

        $newId = DB::table('jobs')->insertGetId($filtered);
        if ($newId !== $jobId) {
            throw new \RuntimeException(
                'Could not create job with id '.$jobId.' (got '.$newId.'). Enable manual ids or free ids 301–502.'
            );
        }
    }

    public static function resolveEmployee(string $usernameKey): ?Employee
    {
        $u = trim($usernameKey);
        if ($u === '') {
            return null;
        }

        return Employee::query()->where('username', $u)->first();
    }

    /**
     * Primary division code for logging (CSV divisions field).
     */
    public static function employeeDivisionCode(Employee $e): string
    {
        $raw = strtoupper(trim((string) ($e->divisions ?? '')));
        if ($raw === '') {
            return '';
        }
        $first = trim(explode(',', $raw)[0]);

        return strtoupper($first);
    }
}
