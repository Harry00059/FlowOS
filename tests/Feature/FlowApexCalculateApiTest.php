<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Employee;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class FlowApexCalculateApiTest extends TestCase
{
    use RefreshDatabase;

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
    }

    public function test_flowapex_calculate_requires_authentication(): void
    {
        $response = $this->postJson('/api/flowapex/calculate', [
            'items' => [['name' => 'A', 'qty' => 1, 'vendor' => 1, 'selling' => 2]],
        ]);

        $response->assertStatus(401);
    }

    public function test_flowapex_calculate_explicit_lines_ok(): void
    {
        $employee = Employee::query()->create([
            'name' => 'FlowApex API',
            'username' => 'flowapex_api_'.uniqid(),
            'password' => bcrypt('secret'),
            'role' => 'employee',
            'status' => 'active',
        ]);

        Sanctum::actingAs($employee);

        $response = $this->postJson('/api/flowapex/calculate', [
            'mode' => 'explicit_lines',
            'gst_type' => '18_added',
            'items' => [
                ['name' => 'Item', 'qty' => 2, 'vendor' => 10, 'selling' => 15],
            ],
        ]);

        $response->assertOk();
        $response->assertJsonPath('meta.mode', 'explicit_lines');
        $response->assertJsonPath('meta.source', 'flowapex');
        $response->assertJsonPath('totals.subtotal', 30);
        $response->assertJsonPath('totals.grand_total', 35.4);
    }
}
