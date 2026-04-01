<?php

declare(strict_types=1);

namespace App\Services\Execution;

use App\Models\Employee;
use App\Services\Lyra\LyraEventStore;
use App\Services\Lyra\LyraEventType;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Direct DB customer create for FlowChat (same behavior as legacy FlowApexExecutor path).
 */
final class FlowCustomerDirectCreator
{
    public function __construct(
        private readonly LyraEventStore $lyraEvents,
    ) {}

    /**
     * @param  array<string, mixed>  $payload  Flow intent payload (name, phone, address, …)
     * @return array{type:string,text:string,data:array<string,mixed>,actions:array<int,array<string,mixed>>}
     */
    public function create(Employee $user, array $payload): array
    {
        $name = trim((string) ($payload['name'] ?? ''));
        $digits = preg_replace('/\D+/', '', (string) ($payload['phone'] ?? '')) ?? '';
        if (strlen($digits) >= 10) {
            $digits = substr($digits, -10);
        }
        if ($name === '' || strlen($digits) < 10) {
            return [
                'type' => 'error',
                'text' => 'Customer name and a valid phone number are required.',
                'data' => [],
                'actions' => [],
            ];
        }
        if (! Schema::hasTable('customers')) {
            return [
                'type' => 'error',
                'text' => 'Customer records are not available.',
                'data' => [],
                'actions' => [],
            ];
        }
        try {
            $dup = DB::table('customers')->where('mobile', $digits)->value('id');
            if ($dup !== null) {
                return [
                    'type' => 'error',
                    'text' => 'A customer with this mobile number already exists.',
                    'data' => ['existing_customer_id' => (int) $dup],
                    'actions' => [],
                ];
            }
        } catch (\Throwable) {
            return [
                'type' => 'error',
                'text' => 'Could not verify duplicate customers.',
                'data' => [],
                'actions' => [],
            ];
        }

        $divisionId = (int) ($user->division_id ?? 0);
        if ($divisionId <= 0 && Schema::hasTable('divisions')) {
            try {
                $divisionId = (int) (DB::table('divisions')->orderBy('id')->value('id') ?? 0);
            } catch (\Throwable) {
                $divisionId = 0;
            }
        }

        $row = [
            'name' => $name,
            'mobile' => $digits,
            'status' => 'active',
            'created_by' => (int) $user->id,
        ];
        $address = trim((string) ($payload['address'] ?? ''));
        if ($address !== '') {
            $row['address'] = $address;
        }
        if ($divisionId > 0) {
            $row['division_id'] = $divisionId;
        }

        $filtered = [];
        foreach ($row as $col => $val) {
            if (Schema::hasColumn('customers', $col)) {
                $filtered[$col] = $val;
            }
        }
        if ($filtered === []) {
            return [
                'type' => 'error',
                'text' => 'Could not build customer row.',
                'data' => [],
                'actions' => [],
            ];
        }

        try {
            $newId = (int) DB::table('customers')->insertGetId($filtered);
        } catch (\Throwable) {
            return [
                'type' => 'error',
                'text' => 'Could not create customer.',
                'data' => [],
                'actions' => [],
            ];
        }

        $this->lyraEvents->insert(
            LyraEventType::CUSTOMER_CREATED,
            null,
            'CREATE_CUSTOMER',
            'customer',
            $newId,
            'employee',
            (int) $user->id,
            ['name' => $name, 'phone' => $digits],
            ['customer_id' => $newId, 'name' => $name],
            'success',
            null,
            ['customer_id' => $newId],
            null,
            null,
            'user',
            'high',
        );

        return [
            'type' => 'success',
            'text' => sprintf('Customer %s created (ID %d).', $name, $newId),
            'data' => [
                'customer_id' => $newId,
                'name' => $name,
                'phone' => $digits,
            ],
            'actions' => [],
        ];
    }
}
