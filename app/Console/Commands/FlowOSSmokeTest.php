<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Employee;
use App\Models\LyraEvent;
use App\Models\LyraSignal;
use App\Services\Lyra\LyraEventType;
use App\Services\Lyra\LyraOverviewService;
use App\Support\Smoke\FlowOSSmokeHarness;
use App\Support\Smoke\FlowOSSmokeScenarios;
use Illuminate\Console\Command;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Throwable;

final class FlowOSSmokeTest extends Command
{
    protected $signature = 'flowos:smoke-test
        {--iterations=75 : Number of mixed stress iterations (50–100 typical)}
        {--skip-stress : Skip the random stress loop}';

    protected $description = 'Full-stack smoke: Lyra → FlowChat → Kairon → Aeron → Aegis → Lyra observation (system validation).';

    /** @var list<string> */
    private array $failures = [];

    private float $totalMs = 0.0;

    private float $peakMs = 0.0;

    private int $scenarioCount = 0;

    /** @var list<float> */
    private array $durationsMs = [];

    private int $passed = 0;

    private int $failed = 0;

    private bool $flowchatReachedAny = false;

    private bool $kaironDecisionAny = false;

    private bool $kaironBlockedScenarioPass = false;

    private bool $aegisScenarioPass = false;

    private bool $lyraSignalsOk = false;

    private bool $lyraInsightsOk = false;

    private bool $anomalyScenarioComplete = false;

    private bool $stressComplete = false;

    private int $lyraFailedEventsBefore = 0;

    private int $lyraSignalRowsBefore = 0;

    public function handle(FlowOSSmokeHarness $harness, LyraOverviewService $overview): int
    {
        $this->failures = [];
        $t0 = microtime(true);

        $this->line('=== FLOWOS FULL SMOKE TEST ===');
        $this->warn('Uses LyraInterfaceService::handle (full HTTP stack). Ensure DB is available (local/staging).');

        Config::set('flowchat.enabled', true);

        $employees = [];
        $bootstrapJobId = 0;
        $bootstrapCustomerName = '';
        $locale = [
            'mobile_admin' => $this->randomMobile(),
            'mobile_employee' => $this->randomMobile(),
            'mobile_norm' => $this->randomMobile(),
        ];

        try {
            if (! Schema::hasTable('employees')) {
                $this->failures[] = 'bootstrap: employees table missing';
            } else {
                $employees = $this->ensureSmokeEmployees();
                $bootstrap = $this->bootstrapContext($harness, $employees['employee'], $locale['mobile_norm']);
                $bootstrapJobId = $bootstrap['job_id'];
                $bootstrapCustomerName = $bootstrap['customer_name'];
                $this->lyraFailedEventsBefore = $this->countExecutionFailedEvents();
                $this->lyraSignalRowsBefore = LyraSignal::query()->count();
            }
        } catch (Throwable $e) {
            $this->failures[] = 'bootstrap exception: '.$e->getMessage();
        }

        $locale['bootstrap_customer_name'] = $bootstrapCustomerName;
        $locale['job_id'] = $bootstrapJobId > 0 ? (string) $bootstrapJobId : '0';

        if ($bootstrapJobId <= 0 && empty($this->failures)) {
            $this->failures[] = 'bootstrap: job id not resolved (create customer/job may have failed)';
        }

        $scenarios = FlowOSSmokeScenarios::definitions();
        $stressIterations = max(50, min(100, (int) $this->option('iterations')));

        foreach ($scenarios as $scenario) {
            $this->runScenarioRow(
                $scenario,
                $employees,
                $harness,
                $locale,
            );
        }

        if (! $this->option('skip-stress')) {
            $this->runStressLoop($harness, $employees, $stressIterations);
        } else {
            $this->stressComplete = true;
        }

        // Lyra overview (Step 7)
        $overviewPayload = [];
        try {
            $request = Request::create('/employee/flowcrew/overview', 'GET', ['hours' => (string) max(1, (int) config('lyra.overview_window_hours', 24))]);
            $overviewPayload = $overview->build($request);
            $this->lyraInsightsOk = is_array($overviewPayload)
                && array_key_exists('insights', $overviewPayload)
                && is_array($overviewPayload['insights']);
            $signals = $overviewPayload['signals'] ?? null;
            $this->lyraSignalsOk = is_array($signals) && $signals !== [];
            $failedAfter = $this->countExecutionFailedEvents();
            if ($signals === [] && $failedAfter > $this->lyraFailedEventsBefore) {
                $this->lyraSignalsOk = true;
            }
        } catch (Throwable $e) {
            $this->failures[] = 'lyra_overview: '.$e->getMessage();
            $this->lyraInsightsOk = false;
            $this->lyraSignalsOk = false;
        }

        $elapsed = (microtime(true) - $t0) * 1000;
        $avg = $this->scenarioCount > 0 ? $this->totalMs / $this->scenarioCount : 0.0;

        $breakdown = $this->computeBreakdown($overviewPayload);

        $overall = $this->failed === 0
            && $breakdown['flow_chat']
            && $breakdown['kairon']
            && $breakdown['aegis']
            && $breakdown['lyra_signals']
            && $breakdown['lyra_insights']
            && $breakdown['anomalies']
            && $breakdown['stress'];

        $report = [
            'timestamp' => now()->toIso8601String(),
            'total_scenarios' => $this->scenarioCount,
            'passed' => $this->passed,
            'failed' => $this->failed,
            'failures' => $this->failures,
            'breakdown' => $breakdown,
            'performance' => [
                'total_ms' => round($elapsed, 2),
                'avg_scenario_ms' => round($avg, 2),
                'peak_scenario_ms' => round($this->peakMs, 2),
            ],
            'overall_pass' => $overall,
            'environment' => (string) config('app.env'),
            'overview_metrics' => $overviewPayload['metrics'] ?? [],
        ];

        Log::info('flowos.smoke_test', $report);

        $this->printFinalReport(
            $breakdown,
            $avg,
            $overall,
            $elapsed,
        );

        return $overall ? self::SUCCESS : self::FAILURE;
    }

    /**
     * @param  array<string, Employee>  $employees
     * @param  array<string, string>  $locale
     * @param  array<string, mixed>  $scenario
     */
    private function runScenarioRow(array $scenario, array $employees, FlowOSSmokeHarness $harness, array $locale): void
    {
        $name = (string) ($scenario['name'] ?? 'unnamed');
        $role = (string) ($scenario['user_role'] ?? 'employee');
        $expected = (string) ($scenario['expected_type'] ?? 'any');
        $repeat = max(1, (int) ($scenario['repeat'] ?? 1));

        $employee = $employees[$role] ?? null;
        if (! $employee instanceof Employee) {
            $this->recordFailure($name, 'unknown user role: '.$role);
            $this->scenarioCount++;
            $this->failed++;

            return;
        }

        $inputTemplate = (string) ($scenario['input'] ?? '');
        if ($name === 'edge_large_payload') {
            $inputTemplate = 'Show status '.str_repeat('PACKET_', 400);
        }

        $message = $this->substituteLocale($inputTemplate, $locale);

        for ($i = 0; $i < $repeat; $i++) {
            $this->executeOne(
                $name.($repeat > 1 ? '_r'.$i : ''),
                $employee,
                $message,
                $expected,
                $harness,
                (string) ($scenario['category'] ?? ''),
            );
        }
    }

    /**
     * @param  array<string, Employee>  $employees
     */
    private function runStressLoop(FlowOSSmokeHarness $harness, array $employees, int $iterations): void
    {
        $messages = FlowOSSmokeScenarios::stressMessagePool();
        $roles = FlowOSSmokeScenarios::stressRoles();
        $this->stressComplete = true;

        for ($i = 0; $i < $iterations; $i++) {
            $role = $roles[array_rand($roles)];
            $employee = $employees[$role] ?? null;
            if (! $employee instanceof Employee) {
                continue;
            }
            $msg = $messages[array_rand($messages)];
            $label = 'stress_mixed_'.$i;
            try {
                $this->executeOne($label, $employee, $msg, 'any', $harness, 'stress');
            } catch (Throwable) {
                $this->stressComplete = false;
                $this->failures[] = $label.': stress iteration uncaught';
            }
        }
    }

    private function executeOne(
        string $scenarioName,
        Employee $employee,
        string $message,
        string $expected,
        FlowOSSmokeHarness $harness,
        string $category,
    ): void {
        $this->scenarioCount++;
        $start = microtime(true);
        $run = [
            'payload' => [],
            'http_status' => 0,
            'throwable' => null,
        ];

        try {
            $run = $harness->runMessage($employee, $message);
        } catch (Throwable $e) {
            $run['throwable'] = $e;
            $this->failures[] = $scenarioName.': harness exception '.$e->getMessage();
        }

        $ms = (microtime(true) - $start) * 1000;
        $this->totalMs += $ms;
        $this->durationsMs[] = $ms;
        $this->peakMs = max($this->peakMs, $ms);

        $payload = $run['payload'];
        $http = (int) ($run['http_status'] ?? 500);

        if ($run['throwable'] !== null) {
            $this->failed++;
            $this->recordFailure($scenarioName, 'throwable: '.$run['throwable']->getMessage());

            return;
        }

        if (! is_array($payload) || ! isset($payload['type'])) {
            $this->failed++;
            $this->recordFailure($scenarioName, 'null or invalid JSON payload');

            return;
        }

        $this->observePipeline($payload, $http, $category);
        $err = $this->validateExpected($expected, $payload, $http);
        if ($err !== null) {
            $this->failed++;
            $this->recordFailure($scenarioName, $err);
        } else {
            $this->passed++;
            $this->markCategorySuccess($category, $payload, $http, $expected);
        }
    }

    private function markCategorySuccess(string $category, array $payload, int $http, string $expected): void
    {
        if ($category === 'aegis' && $expected === 'blocked' && $this->responseBlocked($payload, $http)) {
            $data = $payload['data'] ?? [];
            $attach = (bool) config('flowaegis.attach_to_flowchat_responses', true);
            $aegisBlocked = is_array($data)
                && isset($data['aegis'])
                && is_array($data['aegis'])
                && strtolower(trim((string) ($data['aegis']['status'] ?? ''))) === 'blocked';
            $this->aegisScenarioPass = ! $attach
                || (is_array($data) && isset($data['flow_aegis']))
                || $aegisBlocked;
        }
        if ($category === 'anomaly') {
            $this->anomalyScenarioComplete = true;
        }
        if ($category === 'kairon' && $this->extractKaironStatus($payload) === 'blocked') {
            $this->kaironBlockedScenarioPass = true;
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function observePipeline(array $payload, int $http, string $category): void
    {
        if (! ($http === 403 && (($payload['data']['lyra_gate']['blocked'] ?? false) === true))) {
            $this->flowchatReachedAny = true;
        }
        $data = $payload['data'] ?? [];
        if (! is_array($data)) {
            return;
        }
        if (isset($data['kairon']) && is_array($data['kairon'])) {
            $this->kaironDecisionAny = true;
        }
        if (($data['flowchat_control']['passed_to_kairon'] ?? false) === true) {
            $this->kaironDecisionAny = true;
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function validateExpected(string $expected, array $payload, int $http): ?string
    {
        return match ($expected) {
            'success' => $this->expectSuccess($payload, $http),
            'blocked' => $this->expectBlocked($payload, $http),
            'error' => $this->expectError($payload, $http),
            'any' => null,
            default => 'unknown expected_type '.$expected,
        };
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function expectSuccess(array $payload, int $http): ?string
    {
        if ($http >= 400) {
            return 'success expected, http='.$http;
        }
        $type = (string) ($payload['type'] ?? '');
        if ($type === 'error' || $type === 'blocked') {
            return 'success expected, type='.$type;
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function expectError(array $payload, int $http): ?string
    {
        $type = (string) ($payload['type'] ?? '');
        if ($http >= 400 || $type === 'error') {
            return null;
        }

        return 'error expected, got http='.$http.' type='.$type;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function expectBlocked(array $payload, int $http): ?string
    {
        if ($http === 403 && (($payload['data']['lyra_gate']['blocked'] ?? false) === true)) {
            return null;
        }
        if ($this->extractKaironStatus($payload) === 'blocked') {
            return null;
        }
        if (strtolower(trim((string) ($payload['type'] ?? ''))) === 'blocked') {
            return null;
        }
        if ($this->extractAegisBlockedStatus($payload) === 'blocked') {
            return null;
        }

        return 'blocked expected (Lyra 403 or Kairon blocked), got http='.$http.' type='.((string) ($payload['type'] ?? ''));
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function responseBlocked(array $payload, int $http): bool
    {
        if ($http === 403 && (($payload['data']['lyra_gate']['blocked'] ?? false) === true)) {
            return true;
        }

        return $this->extractKaironStatus($payload) === 'blocked'
            || strtolower(trim((string) ($payload['type'] ?? ''))) === 'blocked'
            || $this->extractAegisBlockedStatus($payload) === 'blocked';
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function extractAegisBlockedStatus(array $payload): string
    {
        $data = $payload['data'] ?? [];
        if (! is_array($data)) {
            return '';
        }
        $a = $data['aegis'] ?? null;
        if (! is_array($a)) {
            return '';
        }

        return strtolower(trim((string) ($a['status'] ?? '')));
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function extractKaironStatus(array $payload): string
    {
        $data = $payload['data'] ?? [];
        if (! is_array($data)) {
            return '';
        }
        $k = $data['kairon'] ?? null;
        if (! is_array($k)) {
            return '';
        }

        return strtolower(trim((string) ($k['status'] ?? '')));
    }

    private function recordFailure(string $scenario, string $reason): void
    {
        $this->failures[] = $scenario.': '.$reason;
    }

    /**
     * @param  array<string, mixed>  $overviewPayload
     * @return array{
     *     flow_chat: bool,
     *     kairon: bool,
     *     aegis: bool,
     *     lyra_signals: bool,
     *     lyra_insights: bool,
     *     anomalies: bool,
     *     stress: bool
     * }
     */
    private function computeBreakdown(array $overviewPayload): array
    {
        $signals = $overviewPayload['signals'] ?? [];

        $signalDelta = LyraSignal::query()->count() > $this->lyraSignalRowsBefore;
        $failDelta = $this->countExecutionFailedEvents() > $this->lyraFailedEventsBefore;

        $lyraSignals = (is_array($signals) && $signals !== []) || $signalDelta || $failDelta;
        $anomalyRows = $overviewPayload['anomalies'] ?? [];
        $anomalyPass = $this->anomalyScenarioComplete
            || $failDelta
            || (is_array($anomalyRows) && $anomalyRows !== []);

        $stressPass = (bool) $this->option('skip-stress') || $this->stressComplete;

        return [
            'flow_chat' => $this->flowchatReachedAny,
            'kairon' => $this->kaironDecisionAny || $this->kaironBlockedScenarioPass,
            'aegis' => $this->aegisScenarioPass || ! (bool) config('flowaegis.enabled', true),
            'lyra_signals' => $lyraSignals,
            'lyra_insights' => $this->lyraInsightsOk,
            'anomalies' => $anomalyPass,
            'stress' => $stressPass,
        ];
    }

    private function printFinalReport(array $breakdown, float $avgMs, bool $overall, float $totalWallMs): void
    {
        $this->newLine();
        $this->line('=== FLOWOS FULL SMOKE TEST ===');
        $this->line('Total Scenarios: '.$this->scenarioCount);
        $this->line('Passed: '.$this->passed);
        $this->line('Failed: '.$this->failed);
        $this->newLine();
        $this->line('Breakdown:');
        $this->line('FlowChat: '.($breakdown['flow_chat'] ? 'PASS' : 'FAIL'));
        $this->line('Kairon: '.($breakdown['kairon'] ? 'PASS' : 'FAIL'));
        $this->line('Aegis: '.($breakdown['aegis'] ? 'PASS' : 'FAIL'));
        $this->line('Lyra Signals: '.($breakdown['lyra_signals'] ? 'PASS' : 'FAIL'));
        $this->line('Lyra Insights: '.($breakdown['lyra_insights'] ? 'PASS' : 'FAIL'));
        $this->line('Anomalies: '.($breakdown['anomalies'] ? 'PASS' : 'FAIL'));
        $this->line('Stress Handling: '.($breakdown['stress'] ? 'PASS' : 'FAIL'));
        $this->newLine();
        $this->line('Performance:');
        $this->line('* Avg Time: '.round($avgMs, 2).' ms');
        $this->line('* Max Time: '.round($this->peakMs, 2).' ms');
        $this->line('* Wall Time: '.round($totalWallMs, 2).' ms');
        $this->newLine();
        $this->line('Overall: '.($overall ? 'PASS' : 'FAIL'));

        if ($this->failures !== []) {
            $this->newLine();
            $this->warn('Failures detail:');
            foreach ($this->failures as $f) {
                $this->line(' - '.$f);
            }
        }
    }

    private function randomMobile(): string
    {
        return '9'.str_pad((string) random_int(100000000, 999999999), 9, '0', STR_PAD_LEFT);
    }

    /**
     * @return array<string, Employee>
     */
    private function ensureSmokeEmployees(): array
    {
        $divisionId = $this->ensureSmokeDivision();
        $out = [];
        foreach (['admin', 'employee', 'accountant'] as $role) {
            $username = 'flowos_smoke_'.$role;
            /** @var Employee $emp */
            $emp = Employee::query()->firstOrCreate(
                ['username' => $username],
                [
                    'name' => 'FlowOS Smoke '.ucfirst($role),
                    'password' => bcrypt('flowos-smoke-not-for-login'),
                    'role' => $role,
                    'status' => 'active',
                    'division_id' => $divisionId,
                ],
            );
            if ((int) $emp->division_id !== (int) $divisionId) {
                $emp->forceFill(['division_id' => $divisionId])->save();
            }
            $out[$role] = $emp;
        }

        return $out;
    }

    private function ensureSmokeDivision(): int
    {
        if (! Schema::hasTable('divisions')) {
            return 1;
        }
        $existing = DB::table('divisions')->where('short_code', 'FSM')->first();
        if ($existing !== null) {
            return (int) $existing->id;
        }

        return (int) DB::table('divisions')->insertGetId([
            'short_code' => 'FSM',
            'name' => 'FlowOS Smoke',
            'created_at' => now(),
        ]);
    }

    /**
     * @return array{job_id: int, customer_name: string}
     */
    private function bootstrapContext(FlowOSSmokeHarness $harness, Employee $employee, string $mobile): array
    {
        $tag = substr(bin2hex(random_bytes(3)), 0, 6);
        $customerName = 'FlowOSSmoke'.$tag;
        $r1 = $harness->runMessage($employee, 'Add customer '.$customerName.' '.$mobile);
        if (! $this->bootstrapHarnessStepSucceeded($r1)) {
            $p1 = $r1['payload'] ?? [];
            Log::warning('flowos.edge_case', [
                'case' => 'bootstrap_r1_failed',
                'customer_name' => $customerName,
                'r1_type' => $p1['type'] ?? null,
                'r1_http' => $r1['http_status'] ?? null,
                'r1_text' => $p1['text'] ?? null,
            ]);

            return ['job_id' => 0, 'customer_name' => $customerName];
        }

        $customerId = (int) DB::table('customers')->where('mobile', $mobile)->value('id');
        if ($customerId <= 0) {
            Log::warning('flowos.edge_case', [
                'case' => 'bootstrap_customer_missing_after_create',
                'mobile_suffix' => substr($mobile, -4),
            ]);

            return ['job_id' => 0, 'customer_name' => $customerName];
        }

        $r2 = $harness->runMessage($employee, 'Create job for '.$customerName.' visiting card repair');
        if (($r1['throwable'] ?? null) === null && ($r2['throwable'] ?? null) === null) {
            $p1 = $r1['payload'] ?? [];
            $p2 = $r2['payload'] ?? [];
            if ($this->bootstrapPayloadSucceeded($p1, (int) ($r1['http_status'] ?? 500))
                && $this->bootstrapPayloadSucceeded($p2, (int) ($r2['http_status'] ?? 500))) {
                $this->kaironDecisionAny = true;
            }
        }

        $jobId = 0;
        if ($customerId > 0 && Schema::hasTable('jobs')) {
            $jobId = (int) DB::table('jobs')->where('customer_id', $customerId)->orderByDesc('id')->value('id');
        }

        if ($jobId <= 0) {
            $p1 = $r1['payload'] ?? [];
            $p2 = $r2['payload'] ?? [];
            Log::warning('flowos.edge_case', [
                'case' => 'bootstrap_job_unresolved',
                'customer_name' => $customerName,
                'customer_id' => $customerId,
                'r1_type' => $p1['type'] ?? null,
                'r1_http' => $r1['http_status'] ?? null,
                'r1_ok' => $this->bootstrapHarnessStepSucceeded($r1),
                'r2_type' => $p2['type'] ?? null,
                'r2_http' => $r2['http_status'] ?? null,
                'r2_text' => $p2['text'] ?? null,
            ]);
        }

        return ['job_id' => $jobId, 'customer_name' => $customerName];
    }

    /**
     * @param  array<string, mixed>  $run  Harness result row from {@see FlowOSSmokeHarness::runMessage}
     */
    private function bootstrapHarnessStepSucceeded(array $run): bool
    {
        if (($run['throwable'] ?? null) !== null) {
            return false;
        }
        $http = (int) ($run['http_status'] ?? 500);
        $payload = $run['payload'] ?? [];

        return $this->bootstrapPayloadSucceeded($payload, $http);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function bootstrapPayloadSucceeded(array $payload, int $http): bool
    {
        if ($http >= 400) {
            return false;
        }
        $t = strtolower(trim((string) ($payload['type'] ?? '')));

        // Bootstrap must observe a real mutation success; selection/confirmation/fallback are not sufficient.
        return $t === 'success';
    }

    /**
     * @param  array<string, string>  $locale
     */
    private function substituteLocale(string $message, array $locale): string
    {
        $repl = [];
        foreach ($locale as $k => $v) {
            $repl['{'.$k.'}'] = $v;
        }

        return strtr($message, $repl);
    }

    private function countExecutionFailedEvents(): int
    {
        if (! Schema::hasTable('lyra_events')) {
            return 0;
        }

        try {
            return (int) LyraEvent::query()
                ->where('event_type', LyraEventType::EXECUTION_EVENT)
                ->where('execution_status', 'failed')
                ->count();
        } catch (Throwable) {
            return 0;
        }
    }
}
