<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Services\FlowchatEmbedService;
use App\Services\GeneralJobViewService;
use App\Support\AccountantSidebarNav;
use App\Support\AdminSidebarNav;
use App\Support\EmployeeDashboard;
use App\Support\EmployeeSidebarNav;
use App\Support\FlowchatEmbedPresentation;
use App\Support\InvoicePdfToken;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

/**
 * Non-CP job sheet (legacy jobs/view.php).
 */
class JobViewController extends Controller
{
    public function show(Request $request, int $job, GeneralJobViewService $svc): View|RedirectResponse
    {
        /** @var Employee|null $user */
        $user = $request->user();
        if (! $user instanceof Employee) {
            abort(403);
        }

        $jobRow = $svc->loadJob($job);
        if ($jobRow === null) {
            abort(404);
        }

        if (! $svc->isGeneralJob($jobRow)) {
            return redirect()->route('employee.jobs.cp', $job);
        }

        if (! $svc->userCanView($jobRow, $user)) {
            abort(403);
        }

        return $this->renderGeneralView($request, $job, $jobRow, $svc);
    }

    public function store(Request $request, int $job, GeneralJobViewService $svc): RedirectResponse
    {
        /** @var Employee|null $user */
        $user = $request->user();
        if (! $user instanceof Employee) {
            abort(403);
        }

        $jobRow = $svc->loadJob($job);
        if ($jobRow === null || ! $svc->isGeneralJob($jobRow) || ! $svc->userCanView($jobRow, $user)) {
            abort(404);
        }

        $action = trim((string) $request->input('action', ''));
        $role = strtolower(trim((string) ($user->role ?? '')));
        $empId = (int) $user->id;
        $assigned = isset($jobRow->assigned_to) ? (int) $jobRow->assigned_to : null;
        $canEdit = sst_job_can_edit_sheet($role, $empId, $assigned);

        if ($action === 'quick_note' && $canEdit) {
            $err = $svc->quickNote($request, $job, $empId);

            return $err === null
                ? redirect()->route('employee.jobs.show', $job)
                : redirect()->route('employee.jobs.show', $job)->with('error', $err);
        }

        if ($action === 'record_payment_job' && in_array($role, ['admin', 'employee', 'accountant'], true)) {
            $err = $svc->recordPayment($request, $job, $user);

            return $err === null
                ? redirect()->route('employee.jobs.show', $job)->with('success', 'Payment recorded successfully.')
                : redirect()->route('employee.jobs.show', $job)->with('error', $err);
        }

        if ($action === 'assign_technician' && $role === 'admin') {
            $err = $svc->assignTechnician($request, $jobRow, $job, $empId);

            return $err === null
                ? redirect()->route('employee.jobs.show', $job)
                : redirect()->route('employee.jobs.show', $job)->with('error', $err);
        }

        if ($action === 'save_job_sheet_meta' && $canEdit) {
            $err = $svc->saveJobSheetMeta($request, $job);

            return $err === null
                ? redirect()->route('employee.jobs.show', $job)
                : redirect()->route('employee.jobs.show', $job)->with('error', $err);
        }

        if ($action === 'checklist_toggle' && $canEdit) {
            $svc->checklistToggle($request, $job, $empId);

            return redirect()->route('employee.jobs.show', $job);
        }

        if ($action === 'init_qc_checklist' && $canEdit) {
            $svc->initQcChecklist($job, $empId);

            return redirect()->route('employee.jobs.show', $job);
        }

        if ($action === 'add_timeline' && $canEdit) {
            $err = $svc->addTimelineUpdate($request, $jobRow, $job, $empId);

            return $err === null
                ? redirect()->route('employee.jobs.show', $job)
                : redirect()->route('employee.jobs.show', $job)->with('error', $err);
        }

        if ($action === 'intake_upload' && $role !== 'admin' && $canEdit) {
            $err = $svc->intakeUpload($request, $jobRow, $job, $empId);

            return $err === null
                ? redirect()->route('employee.jobs.show', $job)
                : redirect()->route('employee.jobs.show', $job)->with('error', $err);
        }

        if ($action === 'intake_skip' && $role !== 'admin' && $canEdit) {
            $svc->intakeSkip($request, $job, $empId);

            return redirect()->route('employee.jobs.show', $job);
        }

        if ($action === 'credential_save' && $role !== 'admin' && $canEdit) {
            $svc->credentialSave($request, $job);

            return redirect()->route('employee.jobs.show', $job);
        }

        return redirect()->route('employee.jobs.show', $job);
    }

    /**
     * @param  object  $jobRow
     */
    private function renderGeneralView(Request $request, int $jobId, $jobRow, GeneralJobViewService $svc): View
    {
        /** @var Employee $user */
        $user = $request->user();
        $role = strtolower(trim((string) ($user->role ?? '')));
        $empId = (int) $user->id;
        $assigned = isset($jobRow->assigned_to) ? (int) $jobRow->assigned_to : null;

        $adminNav = match ($role) {
            'admin' => AdminSidebarNav::items('jobs'),
            'accountant' => AccountantSidebarNav::items('invoices'),
            default => EmployeeSidebarNav::items('jobs'),
        };

        $breadcrumbRoot = match ($role) {
            'admin' => route('admin.dashboard'),
            'accountant' => route('accountant.dashboard'),
            default => route('employee.dashboard'),
        };
        $breadcrumbRootLabel = match ($role) {
            'admin' => 'Admin',
            'accountant' => 'Accountant',
            default => 'Home',
        };
        $jobsIndexUrl = match ($role) {
            'admin' => route('admin.jobs.index'),
            'accountant' => route('invoices.index'),
            default => route('employee.jobs.index'),
        };

        $timelineRows = $svc->loadTimeline($jobId);
        foreach ($timelineRows as $tl) {
            $et = (string) ($tl->entry_type ?? 'note');
            $tl->flowos_tl_filter = in_array($et, ['status_change', 'file', 'note'], true) ? $et : 'note';
        }
        $unresolvedNotes = $svc->unresolvedNotesCount($jobId);
        $jobInvoices = $svc->loadJobInvoices($jobId);
        $paymentHistory = $svc->loadPaymentHistory($jobInvoices);
        $workloadByEmp = $svc->workloadByEmployee();
        $customerId = isset($jobRow->customer_id) ? (int) $jobRow->customer_id : null;
        $customerStats = $svc->customerStats($customerId > 0 ? $customerId : null);

        $jobArr = json_decode(json_encode($jobRow), true) ?? [];
        $finance = sst_job_finance_from_invoices($jobArr, $jobInvoices);
        $primaryInvoice = $jobInvoices[0] ?? null;
        $taxBreakdown = sst_job_tax_breakdown($jobArr, $primaryInvoice);

        $totalAmount = (float) $finance['total_amount'];
        $amountPaid = (float) $finance['amount_paid'];
        $balance = (float) $finance['balance'];
        $payPct = $totalAmount > 0 ? min(100, (int) round(($amountPaid / $totalAmount) * 100)) : 0;

        $statusWorkflow = sst_job_status_workflow();
        $wfIdx = array_search((string) ($jobRow->status ?? ''), $statusWorkflow, true);
        $wfPct = $wfIdx !== false ? (int) round((($wfIdx + 1) / max(1, count($statusWorkflow))) * 100) : 0;

        $canEdit = sst_job_can_edit_sheet($role, $empId, $assigned);

        $checklistRows = $svc->loadChecklistRows($jobId, $jobRow);
        $qcTotal = count($checklistRows);
        $qcDone = 0;
        foreach ($checklistRows as $qrow) {
            if (! empty($qrow->is_done)) {
                $qcDone++;
            }
        }
        $qcPct = $qcTotal > 0 ? (int) round(($qcDone / $qcTotal) * 100) : 0;

        $pdfUrl = null;
        $shareUrl = null;
        if ($primaryInvoice !== null && isset($primaryInvoice['id'])) {
            $invId = (int) $primaryInvoice['id'];
            $pdfUrl = InvoiceListController::pdfUrl($invId);
            $shareUrl = url()->route('invoices.public-share', ['invoice' => $invId, 't' => InvoicePdfToken::make($invId)]);
        }

        $printUrl = $primaryInvoice !== null && isset($primaryInvoice['id'])
            ? route('invoices.show', ['invoice' => (int) $primaryInvoice['id']])
            : null;

        $mobileClean = preg_replace('/\D+/', '', (string) ($jobRow->mobile ?? ''));
        if (strlen($mobileClean) === 12 && str_starts_with($mobileClean, '91')) {
            $mobileClean = substr($mobileClean, 2);
        }
        if (strlen($mobileClean) === 11 && str_starts_with($mobileClean, '0')) {
            $mobileClean = substr($mobileClean, 1);
        }
        $waNumber = strlen($mobileClean) >= 10 ? '91'.$mobileClean : '';

        $flowchatHref = url('/flowchat/#job-'.$jobId);
        $fcThreadId = $svc->flowchatThreadId($jobId);

        $fcUnread = 0;
        if ($fcThreadId > 0) {
            $fcUnread = app(FlowchatEmbedService::class)->unreadCountForEmployee($fcThreadId, $empId);
        }

        $stLower = strtolower((string) ($jobRow->status ?? ''));
        $priLower = strtolower((string) ($jobRow->priority ?? 'normal'));
        $canRecordPay = $balance > 0
            && in_array($role, ['admin', 'employee', 'accountant'], true)
            && ($role !== 'employee' || (int) ($jobRow->assigned_to ?? 0) === $empId);
        $etaOverdue = false;
        if (! empty($jobRow->eta_datetime) && ! in_array($stLower, ['completed', 'delivered', 'cancelled'], true)) {
            $etaOverdue = strtotime((string) $jobRow->eta_datetime) < time();
        }

        $eodCutoff = (string) config('flow.data_cutoff_date', '2026-03-01');
        $jobTs = ! empty($jobRow->start_time) ? (string) $jobRow->start_time : ((string) ($jobRow->created_at ?? 'now'));
        $jobDate = date('Y-m-d', strtotime($jobTs));
        $inEodScope = $jobDate >= $eodCutoff;
        $isApproved = Schema::hasColumn('jobs', 'admin_approved') && ! empty($jobRow->admin_approved);

        $hasApprovedAtCol = Schema::hasColumn('jobs', 'approved_at');
        $approvedAtDisplay = ($hasApprovedAtCol && ! empty($jobRow->approved_at))
            ? Carbon::parse($jobRow->approved_at)->format('d M Y, h:i A')
            : null;

        $shortCode = strtolower(trim((string) ($jobRow->short_code ?? '')));
        $serviceType = (string) ($jobRow->service_type ?? '');
        $isCctv = ($shortCode === 'gc' && in_array($serviceType, ['CCTV Installation', 'CCTV Service'], true));
        if ($isCctv) {
            $createInvoiceUrl = route('cctv-quotations.create', ['job_id' => $jobId]);
        } else {
            $createInvoiceUrl = route('invoices.add', ['job_id' => $jobId]);
        }

        $invoiceListUrl = route('invoices.index', array_filter(['job_id' => $jobId]));

        $employeesForAssign = $role === 'admin' ? $svc->employeesForAssign() : [];

        $hasIntake = ! empty($jobRow->intake_snap_path ?? null);
        $showIntakeBlock = ! $hasIntake && $stLower !== 'completed' && $role !== 'admin';
        $showCredential = $stLower !== 'completed'
            && empty($jobRow->checkout_confirmed ?? null)
            && $role !== 'admin';

        $aiFinalDescription = Schema::hasColumn('jobs', 'ai_final_description')
            ? (trim((string) ($jobRow->ai_final_description ?? '')) !== '' ? (string) $jobRow->ai_final_description : null)
            : null;

        $canAiFinalSummary = Schema::hasColumn('jobs', 'ai_final_description');
        $aiRegenUsed = $canAiFinalSummary && Schema::hasColumn('jobs', 'ai_final_regen_used')
            ? (int) ($jobRow->ai_final_regen_used ?? 0) === 1
            : false;
        $showAiGenerate = $canAiFinalSummary
            && in_array($stLower, ['completed', 'delivered'], true)
            && $aiFinalDescription === null;
        $showAiRegenerate = $canAiFinalSummary
            && $stLower === 'completed'
            && $aiFinalDescription !== null
            && ! $aiRegenUsed;

        $credentialRevealUrl = null;
        if (($showCredential ?? false)
            && (trim((string) ($jobRow->customer_username ?? '')) !== ''
                || trim((string) ($jobRow->customer_password_encrypted ?? '')) !== '')) {
            $credentialRevealUrl = route('employee.jobs.credentials.reveal', $jobId);
        }
        $aiFinalSummaryUrl = route('employee.jobs.ai-final-summary', $jobId);

        return view('employee.jobs.show', [
            'adminNav' => $adminNav,
            'mobileNavActive' => 'jobs',
            'breadcrumbRootUrl' => $breadcrumbRoot,
            'breadcrumbRootLabel' => $breadcrumbRootLabel,
            'jobsIndexUrl' => $jobsIndexUrl,
            'job' => $jobRow,
            'jobId' => $jobId,
            'timelineRows' => $timelineRows,
            'jobInvoices' => $jobInvoices,
            'paymentHistory' => $paymentHistory,
            'customerStats' => $customerStats,
            'finance' => $finance,
            'primaryInvoice' => $primaryInvoice,
            'taxBreakdown' => $taxBreakdown,
            'totalAmount' => $totalAmount,
            'amountPaid' => $amountPaid,
            'balance' => $balance,
            'payPct' => $payPct,
            'wfPct' => $wfPct,
            'statusWorkflow' => $statusWorkflow,
            'phaseTags' => GeneralJobViewService::PHASE_TAGS,
            'allowedStatuses' => sst_job_allowed_statuses(),
            'canEdit' => $canEdit,
            'unresolvedNotes' => $unresolvedNotes,
            'pdfUrl' => $pdfUrl,
            'shareUrl' => $shareUrl,
            'printUrl' => $printUrl,
            'waNumber' => $waNumber,
            'callHref' => EmployeeDashboard::callHref($jobRow),
            'flowchatHref' => $flowchatHref,
            'fcThreadId' => $fcThreadId,
            'fcUnread' => $fcUnread,
            'flowchatEmbedApiUrl' => route('employee.flowchat.embed.api'),
            'flowchatSseUrl' => route('employee.flowchat.embed.sse'),
            'isNew' => $request->boolean('new'),
            'role' => $role,
            'employeeEditUrl' => route('employee.jobs.edit', $jobId),
            'crmCustomerUrl' => $customerId > 0 ? route('crm.customers.show', $customerId) : null,
            'newJobUrl' => route('employee.jobs.create'),
            'viewStoreUrl' => route('employee.jobs.view.store', $jobId),
            'etaOverdue' => $etaOverdue,
            'inEodScope' => $inEodScope,
            'isApproved' => $isApproved,
            'qcTotal' => $qcTotal,
            'qcDone' => $qcDone,
            'qcPct' => $qcPct,
            'checklistRows' => $checklistRows,
            'workloadByEmp' => $workloadByEmp,
            'employeesForAssign' => $employeesForAssign,
            'createInvoiceUrl' => $createInvoiceUrl,
            'invoiceListUrl' => $invoiceListUrl,
            'hasIntake' => $hasIntake,
            'showIntakeBlock' => $showIntakeBlock,
            'showCredential' => $showCredential,
            'aiFinalDescription' => $aiFinalDescription,
            'credentialRevealUrl' => $credentialRevealUrl,
            'aiFinalSummaryUrl' => $aiFinalSummaryUrl,
            'showAiGenerate' => $showAiGenerate,
            'showAiRegenerate' => $showAiRegenerate,
            'aiRegenUsed' => $aiRegenUsed,
            'canAiFinalSummary' => $canAiFinalSummary,
            'features' => [
                'jobs_enabled' => true,
                'has_approved_at' => $hasApprovedAtCol,
            ],
            'approvedAtDisplay' => $approvedAtDisplay,
            'stLower' => $stLower,
            'pri' => $priLower,
            'canRecordPay' => $canRecordPay,
            'flowchatEmbedPlaceholder' => FlowchatEmbedPresentation::inputPlaceholder($role),
        ]);
    }
}
