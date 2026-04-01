<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Employee;
use App\Support\Smoke\FlowChatSmokeHarness;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/**
 * Real {@see FlowChatController} via {@see FlowChatSmokeHarness}: CREATE_CUSTOMER then CREATE_JOB.
 *
 * @group flowchat
 */
#[Group('flowchat')]
final class FlowChatCreateEntitySmokeTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        if (! extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped(
                'pdo_sqlite is required (phpunit.xml uses sqlite :memory:). Enable the extension or run on an image that includes it.',
            );
        }
    }

    protected function setUp(): void
    {
        parent::setUp();

        try {
            DB::connection()->getPdo();
        } catch (\Throwable) {
            $this->markTestSkipped('Database is not available (PDO / driver).');
        }
    }

    public function test_flowchat_smoke_creates_customer_then_job(): void
    {
        DB::table('divisions')->insert([
            'id' => 1,
            'short_code' => 'GC',
            'name' => 'General',
            'created_at' => now(),
        ]);

        $employee = Employee::query()->create([
            'name' => 'Flow Smoke Employee',
            'username' => 'flow_smoke_exec',
            'password' => bcrypt('secret'),
            'role' => 'employee',
            'status' => 'active',
            'division_id' => 1,
        ]);

        $customerName = 'FlowSmokePerson';
        $mobile = '9876543210';

        /** @var FlowChatSmokeHarness $harness */
        $harness = app(FlowChatSmokeHarness::class);

        $createCustomer = $harness->runMessage($employee, sprintf('Add customer %s %s', $customerName, $mobile));
        $this->assertNull($createCustomer['throwable'], $createCustomer['raw_body'] ?: '');
        $this->assertSame(200, $createCustomer['http_status'], $createCustomer['raw_body']);
        $payload = $createCustomer['payload'];
        $this->assertSame('success', $payload['type'] ?? null, json_encode($payload, JSON_THROW_ON_ERROR));
        $this->assertStringContainsStringIgnoringCase('created', (string) ($payload['text'] ?? ''));

        $this->assertDatabaseHas('customers', [
            'name' => $customerName,
            'mobile' => $mobile,
        ]);

        $createJob = $harness->runMessage($employee, sprintf('Create job for %s visiting card', $customerName));
        $this->assertNull($createJob['throwable'], $createJob['raw_body'] ?: '');
        $this->assertSame(200, $createJob['http_status'], $createJob['raw_body']);
        $jobPayload = $createJob['payload'];
        $this->assertSame('success', $jobPayload['type'] ?? null, json_encode($jobPayload, JSON_THROW_ON_ERROR));

        $customerId = (int) DB::table('customers')->where('mobile', $mobile)->value('id');
        $this->assertGreaterThan(0, $customerId);

        $this->assertTrue(
            DB::table('jobs')->where('customer_id', $customerId)->exists(),
            'Expected a job row for the resolved customer.',
        );

        $this->assertGreaterThanOrEqual(
            1,
            DB::table('lyra_events')->where('event_type', 'customer_created')->count(),
        );
        $this->assertGreaterThanOrEqual(
            1,
            DB::table('lyra_events')->where('event_type', 'job_created')->count(),
        );
    }
}
