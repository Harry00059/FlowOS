<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Controllers\LyraChatController;
use App\Models\Employee;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

#[Group('lyra')]
final class LyraChatRoleGateTest extends TestCase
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
    }

    /**
     * @return array{status: int, payload: array<string, mixed>}
     */
    private function runLyra(Employee $employee, string $message, string $confirmToken = ''): array
    {
        Config::set('flowchat.enabled', true);
        RateLimiter::clear(sprintf('flowchat:command:%d', (int) $employee->id));

        $body = $confirmToken !== '' ? ['message' => $message, 'confirm_token' => $confirmToken] : ['message' => $message];
        $request = Request::create('/employee/lyra/command', 'POST', $body);
        $request->headers->set('Accept', 'application/json');
        $request->setUserResolver(static fn (): Employee => $employee);
        Auth::guard('web')->login($employee);

        $response = app(LyraChatController::class)->handle($request);
        $decoded = json_decode($response->getContent(), true);

        return [
            'status' => $response->getStatusCode(),
            'payload' => is_array($decoded) ? $decoded : [],
        ];
    }

    private function seedDivisionAndEmployees(): array
    {
        DB::table('divisions')->insert([
            'id' => 1,
            'short_code' => 'GC',
            'name' => 'General',
            'created_at' => now(),
        ]);

        /** @var Employee $admin */
        $admin = Employee::query()->create([
            'name' => 'Lyra Admin',
            'username' => 'lyra_admin_test',
            'password' => bcrypt('secret'),
            'role' => 'admin',
            'status' => 'active',
            'division_id' => 1,
        ]);

        /** @var Employee $employee */
        $employee = Employee::query()->create([
            'name' => 'Lyra Employee',
            'username' => 'lyra_employee_test',
            'password' => bcrypt('secret'),
            'role' => 'employee',
            'status' => 'active',
            'division_id' => 1,
        ]);

        /** @var Employee $accountant */
        $accountant = Employee::query()->create([
            'name' => 'Lyra Accountant',
            'username' => 'lyra_accountant_test',
            'password' => bcrypt('secret'),
            'role' => 'accountant',
            'status' => 'active',
            'division_id' => 1,
        ]);

        return ['admin' => $admin, 'employee' => $employee, 'accountant' => $accountant];
    }

    public function test_admin_is_blocked_on_mutating_flowchat_command(): void
    {
        $users = $this->seedDivisionAndEmployees();
        $out = $this->runLyra($users['admin'], 'Add customer GateTest 9876543210');

        $this->assertSame(403, $out['status']);
        $this->assertSame('error', $out['payload']['type'] ?? null);
        $this->assertSame(
            'You are not allowed to perform this action.',
            $out['payload']['text'] ?? null,
        );
        $this->assertTrue($out['payload']['data']['lyra_gate']['blocked'] ?? false);
    }

    public function test_admin_can_run_read_only_query(): void
    {
        $users = $this->seedDivisionAndEmployees();
        $out = $this->runLyra($users['admin'], 'show orders');

        $this->assertNotSame(403, $out['status']);
        $this->assertSame('insights', $out['payload']['data']['lyra']['response_tone'] ?? null);
        $this->assertContains('View report', $out['payload']['data']['lyra']['ui_hints'] ?? []);
    }

    public function test_accountant_blocked_on_non_finance_read_query(): void
    {
        $users = $this->seedDivisionAndEmployees();
        $out = $this->runLyra($users['accountant'], 'show orders');

        $this->assertSame(403, $out['status']);
        $this->assertSame('error', $out['payload']['type'] ?? null);
    }

    public function test_accountant_allowed_on_invoice_read_query(): void
    {
        $users = $this->seedDivisionAndEmployees();
        $out = $this->runLyra($users['accountant'], 'list invoices');

        $this->assertNotSame(403, $out['status']);
        $this->assertSame('finance', $out['payload']['data']['lyra']['response_tone'] ?? null);
    }

    public function test_employee_passes_gate_for_mutating_command_and_gets_task_tone(): void
    {
        $users = $this->seedDivisionAndEmployees();
        $out = $this->runLyra($users['employee'], 'Add customer EmpGate 9876500001');

        $this->assertNotSame(403, $out['status']);
        $this->assertSame('tasks', $out['payload']['data']['lyra']['response_tone'] ?? null);
    }

    public function test_unknown_role_is_blocked(): void
    {
        $this->seedDivisionAndEmployees();

        /** @var Employee $intern */
        $intern = Employee::query()->create([
            'name' => 'Lyra Intern',
            'username' => 'lyra_intern_test',
            'password' => bcrypt('secret'),
            'role' => 'intern',
            'status' => 'active',
            'division_id' => 1,
        ]);

        $out = $this->runLyra($intern, 'show orders');

        $this->assertSame(403, $out['status']);
        $this->assertSame('unknown_role', $out['payload']['data']['lyra_gate']['reason'] ?? null);
    }
}
