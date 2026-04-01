<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Employee;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class FlowOsInternalApiTest extends TestCase
{
    use RefreshDatabase;

    private const TOKEN = 'flowos-internal-test-token';

    protected function beforeRefreshingDatabase(): void
    {
        if (! extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped('pdo_sqlite is required.');
        }
    }

    protected function setUp(): void
    {
        parent::setUp();

        try {
            DB::connection()->getPdo();
        } catch (\Throwable) {
            $this->markTestSkipped('Database is not available.');
        }

        config(['services.flowos.internal_api_token' => self::TOKEN]);
    }

    /**
     * @return array<string, string>
     */
    private function internalHeaders(Employee $employee): array
    {
        return [
            'Authorization' => 'Bearer '.self::TOKEN,
            'X-FlowOS-Employee-Id' => (string) $employee->id,
            'Accept' => 'application/json',
        ];
    }

    public function test_customers_requires_bearer_token(): void
    {
        $employee = $this->makeEmployee();

        $response = $this->postJson('/api/v1/customers', [
            'name' => 'Acme',
            'mobile' => '9876543210',
        ], [
            'X-FlowOS-Employee-Id' => (string) $employee->id,
            'Accept' => 'application/json',
        ]);

        $response->assertStatus(401);
        $response->assertJson(['success' => false, 'message' => 'Unauthorized.']);
    }

    public function test_customers_requires_acting_employee_header(): void
    {
        $response = $this->postJson('/api/v1/customers', [
            'name' => 'Acme',
            'mobile' => '9876543210',
        ], [
            'Authorization' => 'Bearer '.self::TOKEN,
            'Accept' => 'application/json',
        ]);

        $response->assertStatus(403);
        $response->assertJsonPath('success', false);
    }

    public function test_customers_rejects_unknown_employee_id(): void
    {
        $response = $this->postJson('/api/v1/customers', [
            'name' => 'Acme',
            'mobile' => '9876543210',
        ], [
            'Authorization' => 'Bearer '.self::TOKEN,
            'X-FlowOS-Employee-Id' => '999999',
            'Accept' => 'application/json',
        ]);

        $response->assertStatus(404);
        $response->assertJsonPath('success', false);
    }

    public function test_customers_create_returns_customer_id(): void
    {
        $employee = $this->makeEmployee();

        $response = $this->postJson('/api/v1/customers', [
            'name' => 'API Customer',
            'mobile' => '9123456789',
        ], $this->internalHeaders($employee));

        $response->assertOk();
        $response->assertJson(['success' => true]);
        $response->assertJsonStructure(['data' => ['customer_id', 'message']]);
        $this->assertDatabaseHas('customers', [
            'name' => 'API Customer',
            'mobile' => '9123456789',
        ]);
    }

    public function test_jobs_create_returns_job_id(): void
    {
        $employee = $this->makeEmployee();
        $divisionId = $this->seedDivision('GC');
        $customerId = $this->seedCustomer($employee->id);

        $response = $this->postJson('/api/v1/jobs', [
            'customer_id' => $customerId,
            'division_id' => $divisionId,
            'service_type' => 'IT Service',
            'priority' => 'normal',
            'payment_mode' => 'pending',
            'description' => 'Test via API',
        ], $this->internalHeaders($employee));

        $response->assertOk();
        $response->assertJson(['success' => true]);
        $response->assertJsonPath('data.status', 'created');
        $jobId = (int) $response->json('data.job_id');
        $this->assertGreaterThan(0, $jobId);
        $this->assertDatabaseHas('jobs', [
            'id' => $jobId,
            'customer_id' => $customerId,
        ]);
    }

    public function test_job_status_updates(): void
    {
        $employee = $this->makeEmployee();
        $divisionId = $this->seedDivision('GC');
        $customerId = $this->seedCustomer($employee->id);

        $jobId = (int) DB::table('jobs')->insertGetId([
            'job_number' => 'GC-001',
            'division_id' => $divisionId,
            'customer_id' => $customerId,
            'assigned_to' => $employee->id,
            'service_type' => 'IT Service',
            'description' => '',
            'status' => 'Pending',
            'priority' => 'normal',
            'payment_mode' => 'pending',
            'purchase_cost' => 0,
            'total_amount' => 0,
            'advance_paid' => 0,
            'margin' => 0,
            'created_by' => $employee->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->postJson("/api/v1/jobs/{$jobId}/status", [
            'status' => 'Diagnosing',
        ], $this->internalHeaders($employee));

        $response->assertOk();
        $response->assertJson([
            'success' => true,
            'data' => [
                'job_id' => $jobId,
                'status' => 'Diagnosing',
            ],
        ]);
    }

    public function test_validation_errors_use_internal_envelope(): void
    {
        $employee = $this->makeEmployee();

        $response = $this->postJson('/api/v1/customers', [
            'name' => '',
            'mobile' => '',
        ], $this->internalHeaders($employee));

        $response->assertStatus(422);
        $response->assertJson(['success' => false]);
        $this->assertArrayNotHasKey('data', $response->json());
        $this->assertIsString($response->json('message'));
    }

    private function makeEmployee(): Employee
    {
        return Employee::query()->create([
            'name' => 'Internal API Tester',
            'username' => 'internal_api_'.uniqid(),
            'password' => bcrypt('secret'),
            'role' => 'employee',
            'status' => 'active',
        ]);
    }

    private function seedDivision(string $shortCode): int
    {
        return (int) DB::table('divisions')->insertGetId([
            'short_code' => $shortCode,
            'name' => 'Test '.$shortCode,
            'created_at' => now(),
        ]);
    }

    private function seedCustomer(int $createdBy): int
    {
        return (int) DB::table('customers')->insertGetId([
            'name' => 'Job Seed Customer',
            'mobile' => '9'.str_pad((string) random_int(100000000, 999999999), 9, '0', STR_PAD_LEFT),
            'status' => 'active',
            'created_by' => $createdBy,
            'created_at' => now(),
        ]);
    }
}
