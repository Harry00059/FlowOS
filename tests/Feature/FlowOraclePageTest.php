<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\EnforceApprovedDevice;
use App\Models\Employee;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

#[Group('flowos')]
final class FlowOraclePageTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        if (! extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped(
                'pdo_sqlite is required (phpunit.xml uses sqlite :memory:).',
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

        // Routes use EnforceApprovedDevice; actingAs() bypasses login, so no approved-device cache exists.
        $this->withoutMiddleware([EnforceApprovedDevice::class]);
    }

    public function test_guest_is_redirected_from_oracle(): void
    {
        $response = $this->get('/flowos/oracle');

        $response->assertRedirect();
    }

    public function test_authenticated_allowed_roles_receive_oracle_page(): void
    {
        $employee = Employee::query()->create([
            'name' => 'Oracle Tester',
            'username' => 'oracle_tester_'.uniqid(),
            'password' => bcrypt('secret'),
            'role' => 'employee',
            'status' => 'active',
        ]);

        $response = $this->actingAs($employee, 'web')->get('/flowos/oracle');

        $response->assertOk();
        // Inertia embeds the component name as JSON ("FlowOS\/Oracle").
        $response->assertSee("FlowOS\\/Oracle", false);
    }
}
