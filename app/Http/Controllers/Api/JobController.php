<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Helpers\FlowOsInternalApiResponse;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\UpdateJobStatusRequest;
use App\Http\Requests\StoreEmployeeJobRequest;
use App\Services\JobService;
use App\Services\Kairon\Guards\KaironGuardedEmployeeJobEditService;
use App\Services\Kairon\Guards\KaironGuardedJobCreationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;

final class JobController extends Controller
{
    public function store(
        StoreEmployeeJobRequest $request,
        JobService $jobService,
        KaironGuardedJobCreationService $jobs,
    ): JsonResponse {
        $redirect = $jobService->employeeStore($request, $request->validated(), $jobs);

        if (! $redirect instanceof RedirectResponse) {
            return FlowOsInternalApiResponse::error('Unexpected response.', 500);
        }

        $jobId = $this->parseCreatedJobIdFromRedirect($redirect);
        if ($jobId !== null) {
            return FlowOsInternalApiResponse::success([
                'job_id' => $jobId,
                'status' => 'created',
            ]);
        }

        $session = $request->session();
        if ($session->has('error')) {
            return FlowOsInternalApiResponse::error((string) $session->get('error'), 422);
        }

        $validationMsg = FlowOsInternalApiResponse::firstSessionValidationMessage($request);
        if ($validationMsg !== null) {
            return FlowOsInternalApiResponse::error($validationMsg, 422);
        }

        return FlowOsInternalApiResponse::error('Could not create job.', 422);
    }

    public function updateStatus(
        UpdateJobStatusRequest $request,
        int $job,
        KaironGuardedEmployeeJobEditService $editor,
    ): JsonResponse {
        $user = $request->user();
        $empId = (int) $user->id;

        $jobRow = $editor->loadEditableJob($job, $empId);
        if ($jobRow === null) {
            return FlowOsInternalApiResponse::error('Job not found or access denied.', 404);
        }

        $result = $editor->updateStatus($request, $jobRow, $job, $empId);
        if (! ($result['ok'] ?? false)) {
            return FlowOsInternalApiResponse::error((string) ($result['message'] ?? 'Update failed.'), 422);
        }

        $status = DB::table('jobs')->where('id', $job)->value('status');

        return FlowOsInternalApiResponse::success([
            'job_id' => $job,
            'status' => $status !== null ? (string) $status : '',
        ]);
    }

    private function parseCreatedJobIdFromRedirect(RedirectResponse $redirect): ?int
    {
        $url = $redirect->getTargetUrl();
        if (preg_match('#/employee/jobs/(\d+)\b#', $url, $m)) {
            return (int) $m[1];
        }

        $query = parse_url($url, PHP_URL_QUERY);
        if (is_string($query) && $query !== '') {
            parse_str($query, $q);
            if (! empty($q['job_id'])) {
                return (int) $q['job_id'];
            }
        }

        return null;
    }
}
