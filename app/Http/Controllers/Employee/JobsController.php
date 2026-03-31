<?php

declare(strict_types=1);

namespace App\Http\Controllers\Employee;

use App\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreEmployeeJobRequest;
use App\Http\Requests\StoreEmployeeSmartNoteRequest;
use App\Models\Employee;
use App\Services\Kairon\Guards\KaironGuardedEmployeeJobEditService;
use App\Services\Kairon\Guards\KaironGuardedJobCreationService;
use App\Services\JobService;
use App\Support\InertiaProps;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Session;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class JobsController extends Controller
{
    public function __construct(
        private readonly JobService $jobService,
    ) {}

    /**
     * Legacy entry: forwards to the create screen with the same query string as jobs/add.php.
     */
    public function addRedirect(Request $request): RedirectResponse
    {
        $to = route('employee.jobs.create');
        $qs = $request->getQueryString();
        if ($qs !== null && $qs !== '') {
            $to .= '?'.$qs;
        }

        return redirect()->to($to);
    }

    public function create(Request $request): InertiaResponse|RedirectResponse
    {
        return $this->jobService->employeeCreatePage($request);
    }

    public function store(StoreEmployeeJobRequest $request, KaironGuardedJobCreationService $jobs): RedirectResponse
    {
        return $this->jobService->employeeStore($request, $request->validated(), $jobs);
    }

    public function index(Request $request): InertiaResponse
    {
        return Inertia::render('Employee/Jobs/Index', $this->jobService->employeeIndexPayload($request));
    }

    public function edit(int $job, KaironGuardedEmployeeJobEditService $editor): InertiaResponse
    {
        $empId = (int) auth()->id();

        $jobRow = $editor->loadEditableJob($job, $empId);
        if ($jobRow === null) {
            abort(404);
        }

        $resolveStub = 999_999_999;
        $resolveTpl = str_replace(
            (string) $resolveStub,
            '__ID__',
            route('employee.jobs.smart-notes.resolve', ['job' => $job, 'note' => $resolveStub])
        );

        return Inertia::render('Employee/Jobs/Edit', InertiaProps::encode([
            'job' => $jobRow,
            'timeline' => $editor->loadTimeline($job),
            'photos' => $editor->loadJobFiles($job),
            'jobNotes' => $editor->loadSmartNotes($job),
            'allowedStatuses' => sst_job_allowed_statuses(),
            'smartNoteAiUrl' => route('employee.ai.smart-note'),
            'smartNoteStoreUrl' => route('employee.jobs.smart-notes.store', $job),
            'resolveSmartNoteUrlTpl' => $resolveTpl,
            'jobUpdateUrl' => route('employee.jobs.update', $job),
            'jobShowUrl' => route('employee.jobs.show', $job),
            'employeeDashboardUrl' => route('employee.dashboard'),
            'employeeJobsIndexUrl' => route('employee.jobs.index'),
            'formOld' => Session::getOldInput(),
        ]));
    }

    public function update(Request $request, int $job, KaironGuardedEmployeeJobEditService $editor): RedirectResponse
    {
        $empId = (int) auth()->id();
        $jobRow = $editor->loadEditableJob($job, $empId);
        if ($jobRow === null) {
            abort(404);
        }

        $action = trim((string) $request->input('action', ''));

        $result = match ($action) {
            'update_status' => $editor->updateStatus($request, $jobRow, $job, $empId),
            'edit_job' => $editor->editJobDetails($request, $jobRow, $job, $empId),
            'add_note' => $editor->addTimelineNote($request, $job, $empId),
            'intake_upload' => $editor->intakeUpload($request, $jobRow, $job, $empId),
            'upload_photo' => $editor->uploadPhoto($request, $job, $empId),
            default => ['ok' => false, 'message' => 'Unknown action.', 'type' => 'error'],
        };

        $flashKey = ($result['ok'] ?? false) ? 'success' : 'error';

        return redirect()
            ->route('employee.jobs.edit', $job)
            ->with($flashKey, $result['message'] ?? 'Done.');
    }

    public function storeSmartNote(StoreEmployeeSmartNoteRequest $request, int $job, KaironGuardedEmployeeJobEditService $editor): JsonResponse
    {
        /** @var Employee|null $user */
        $user = $request->user();
        if (! $user instanceof Employee) {
            return ApiResponse::error('Unauthorized.', 403);
        }

        if ($editor->jobExistsAndUserCanAccessNotes($job, $user) === null) {
            return ApiResponse::error('Job not found or access denied.', 404);
        }

        if (! Schema::hasTable('job_notes')) {
            return ApiResponse::error('Smart notes are not available.', 503);
        }

        $empId = (int) $user->id;
        $row = $editor->addSmartNote($request, $job, $empId);
        if ($row === null) {
            return ApiResponse::error('Could not save note.', 422);
        }

        return ApiResponse::success([
            'note_id' => (int) $row->id,
            'note' => [
                'id' => (int) $row->id,
                'note' => (string) ($row->note ?? ''),
                'note_type' => (string) ($row->note_type ?? 'customer'),
                'is_resolved' => (int) ($row->is_resolved ?? 0),
                'created_at' => $row->created_at !== null ? (string) $row->created_at : null,
                'emp_name' => (string) ($row->emp_name ?? ''),
            ],
        ], 'Note saved.');
    }

    public function resolveSmartNote(int $job, int $note, KaironGuardedEmployeeJobEditService $editor): JsonResponse
    {
        /** @var Employee|null $user */
        $user = request()->user();
        if (! $user instanceof Employee) {
            return ApiResponse::error('Unauthorized.', 403);
        }

        if ($editor->jobExistsAndUserCanAccessNotes($job, $user) === null) {
            return ApiResponse::error('Job not found or access denied.', 404);
        }

        $result = $editor->resolveSmartNote($job, $note, (int) $user->id);

        if ($result === 'ok') {
            return ApiResponse::success([], 'Resolved.');
        }

        return ApiResponse::error('Note not found or already resolved.', 422);
    }
}
