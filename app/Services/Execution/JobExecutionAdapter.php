<?php

declare(strict_types=1);

namespace App\Services\Execution;

use App\Contracts\CreatesJobs;
use App\Models\Employee;
use App\Services\EmployeeJobEditService;
use App\Services\JobCreationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * FlowChat job create / status update: optional internal API hop with service fallback.
 */
final class JobExecutionAdapter implements CreatesJobs
{
    public function __construct(
        private readonly JobCreationService $jobCreation,
        private readonly EmployeeJobEditService $jobEditor,
    ) {}

    /**
     * @param  array<string, mixed>  $validated
     * @return array{id: int, short_code: string, service_type: string, show_post_create_modal: bool}
     */
    public function create(Request $request, int $employeeId, array $validated): array
    {
        if (! (bool) config('flowos.use_api', false)) {
            return $this->jobCreation->create($request, $employeeId, $validated);
        }

        try {
            $out = $this->createViaInternalApi($employeeId, $validated);
            if ($out !== null) {
                return $out;
            }
        } catch (\Throwable $e) {
            Log::warning('flowos.job_execution_adapter', [
                'message' => $e->getMessage(),
                'employee_id' => $employeeId,
                'phase' => 'create',
            ]);
        }

        return $this->jobCreation->create($request, $employeeId, $validated);
    }

    /**
     * @return array{ok: bool, message: string, type: string}
     */
    public function updateStatus(Request $request, object $job, int $jobId, int $employeeId): array
    {
        if (! (bool) config('flowos.use_api', false)) {
            return $this->jobEditor->updateStatus($request, $job, $jobId, $employeeId);
        }

        try {
            $out = $this->updateStatusViaInternalApi($request, $jobId, $employeeId);
            if ($out !== null) {
                return $out;
            }
        } catch (\Throwable $e) {
            Log::warning('flowos.job_execution_adapter', [
                'message' => $e->getMessage(),
                'employee_id' => $employeeId,
                'job_id' => $jobId,
                'phase' => 'update_status',
            ]);
        }

        return $this->jobEditor->updateStatus($request, $job, $jobId, $employeeId);
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array{id: int, short_code: string, service_type: string, show_post_create_modal: bool}|null
     */
    private function createViaInternalApi(int $employeeId, array $validated): ?array
    {
        $token = config('services.flowos.internal_api_token');
        if (! is_string($token) || $token === '') {
            return null;
        }

        $body = [
            'customer_id' => (int) $validated['customer_id'],
            'division_id' => (int) $validated['division_id'],
            'service_type' => (string) $validated['service_type'],
            'priority' => (string) ($validated['priority'] ?? 'normal'),
            'payment_mode' => (string) ($validated['payment_mode'] ?? 'pending'),
            'description' => (string) ($validated['description'] ?? ''),
        ];
        if (array_key_exists('assigned_to', $validated) && $validated['assigned_to'] !== null) {
            $body['assigned_to'] = (int) $validated['assigned_to'];
        }
        foreach (['purchase_cost', 'total_amount', 'advance_paid'] as $k) {
            if (array_key_exists($k, $validated)) {
                $body[$k] = $validated[$k];
            }
        }

        $url = $this->internalApiUrl('/api/v1/jobs');
        $response = Http::acceptJson()
            ->timeout(60)
            ->withToken($token)
            ->withHeaders(['X-FlowOS-Employee-Id' => (string) $employeeId])
            ->post($url, $body);

        if (! $response->successful()) {
            Log::warning('flowos.job_execution_adapter', [
                'message' => 'Internal API job create failed',
                'status' => $response->status(),
                'body' => $response->body(),
            ]);

            return null;
        }

        /** @var array<string, mixed>|null $json */
        $json = $response->json();
        if (! is_array($json) || empty($json['success'])) {
            Log::warning('flowos.job_execution_adapter', [
                'message' => 'Internal API job create returned unsuccessful envelope',
                'json' => $json,
            ]);

            return null;
        }

        $data = $json['data'] ?? null;
        if (! is_array($data)) {
            return null;
        }

        $jobId = (int) ($data['job_id'] ?? 0);
        if ($jobId <= 0) {
            return null;
        }

        $enriched = $this->enrichJobCreateResult($jobId, (string) $validated['service_type']);
        if ($enriched === null) {
            return null;
        }

        return $enriched;
    }

    /**
     * @return array{id: int, short_code: string, service_type: string, show_post_create_modal: bool}|null
     */
    private function enrichJobCreateResult(int $jobId, string $serviceType): ?array
    {
        if (! Schema::hasTable('jobs')) {
            return null;
        }

        try {
            $row = DB::table('jobs as j')
                ->join('divisions as d', 'd.id', '=', 'j.division_id')
                ->where('j.id', $jobId)
                ->select(['j.service_type', 'd.short_code'])
                ->first();
        } catch (\Throwable) {
            return null;
        }

        if ($row === null) {
            return null;
        }

        $shortCode = strtoupper(trim((string) ($row->short_code ?? 'GC')));
        $st = trim((string) ($row->service_type ?? '')) !== '' ? (string) $row->service_type : $serviceType;
        $showModal = ($shortCode === 'GC' && in_array($st, ['CCTV Installation', 'CCTV Service'], true))
            || ($shortCode === 'CP');

        return [
            'id' => $jobId,
            'short_code' => $shortCode,
            'service_type' => $st,
            'show_post_create_modal' => $showModal,
        ];
    }

    /**
     * @return array{ok: bool, message: string, type: string}|null
     */
    private function updateStatusViaInternalApi(Request $request, int $jobId, int $employeeId): ?array
    {
        $token = config('services.flowos.internal_api_token');
        if (! is_string($token) || $token === '') {
            return null;
        }

        $status = (string) $request->input('status', '');
        $body = [
            'status' => $status,
            'checkout_confirmed' => $request->boolean('checkout_confirmed'),
        ];

        $url = $this->internalApiUrl("/api/v1/jobs/{$jobId}/status");
        $response = Http::acceptJson()
            ->timeout(60)
            ->withToken($token)
            ->withHeaders(['X-FlowOS-Employee-Id' => (string) $employeeId])
            ->post($url, $body);

        if (! $response->successful()) {
            Log::warning('flowos.job_execution_adapter', [
                'message' => 'Internal API job status failed',
                'status' => $response->status(),
                'body' => $response->body(),
            ]);

            return null;
        }

        /** @var array<string, mixed>|null $json */
        $json = $response->json();
        if (! is_array($json) || empty($json['success'])) {
            Log::warning('flowos.job_execution_adapter', [
                'message' => 'Internal API job status returned unsuccessful envelope',
                'json' => $json,
            ]);

            return null;
        }

        $newStatus = (string) (($json['data'] ?? [])['status'] ?? $status);

        return [
            'ok' => true,
            'message' => "Status updated to {$newStatus}.",
            'type' => 'success',
        ];
    }

    private function internalApiUrl(string $path): string
    {
        $base = config('flowos.internal_api_base_url');
        $root = (is_string($base) && $base !== '') ? rtrim($base, '/') : rtrim((string) config('app.url'), '/');

        return $root.$path;
    }
}
