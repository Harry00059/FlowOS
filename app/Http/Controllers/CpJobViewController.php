<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Services\CpJobViewService;
use App\Services\FlowchatEmbedService;
use App\Support\AccountantSidebarNav;
use App\Support\AdminSidebarNav;
use App\Support\EmployeeDashboard;
use App\Support\EmployeeSidebarNav;
use App\Support\FlowchatEmbedPresentation;
use App\Support\InvoicePdfToken;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * CP (Cards & Printing) job sheet — legacy view_cp.php.
 */
class CpJobViewController extends Controller
{
    public function show(Request $request, int $job, CpJobViewService $cp): View|RedirectResponse
    {
        /** @var Employee|null $user */
        $user = $request->user();
        if (! $user instanceof Employee) {
            abort(403);
        }

        $jobRow = $cp->loadJob($job);
        if ($jobRow === null) {
            abort(404);
        }

        if (! $cp->isCpJob($jobRow)) {
            $r = strtolower(trim((string) ($user->role ?? '')));

            return match ($r) {
                'admin' => redirect()->route('admin.jobs.index'),
                'accountant' => redirect()->route('invoices.index'),
                default => redirect()->route('employee.jobs.show', $job),
            };
        }

        if (! $cp->userCanView($jobRow, $user)) {
            abort(403);
        }

        return $this->renderCpView($request, $job, $jobRow, $cp);
    }

    public function store(Request $request, int $job, CpJobViewService $cp): RedirectResponse
    {
        /** @var Employee|null $user */
        $user = $request->user();
        if (! $user instanceof Employee) {
            abort(403);
        }

        $jobRow = $cp->loadJob($job);
        if ($jobRow === null || ! $cp->isCpJob($jobRow) || ! $cp->userCanView($jobRow, $user)) {
            abort(404);
        }

        $action = trim((string) $request->input('action', ''));
        $role = strtolower(trim((string) ($user->role ?? '')));
        $empId = (int) $user->id;
        $assigned = isset($jobRow->assigned_to) ? (int) $jobRow->assigned_to : null;
        $canEdit = sst_job_can_edit_sheet($role, $empId, $assigned);

        if ($action === 'add_proof' && $canEdit) {
            $err = $cp->addProof($request, $job, $empId);

            return $err === null
                ? redirect()->route('employee.jobs.cp', $job)->with('success', 'Proof uploaded.')
                : redirect()->route('employee.jobs.cp', $job)->with('error', $err);
        }

        if ($action === 'add_timeline' && $canEdit) {
            $err = $cp->addTimelineUpdate($request, $jobRow, $job, $empId);

            return $err === null
                ? redirect()->route('employee.jobs.cp', $job)->with('success', 'Timeline updated.')
                : redirect()->route('employee.jobs.cp', $job)->with('error', $err);
        }

        if ($action === 'record_payment_job' && in_array($role, ['admin', 'employee', 'accountant'], true)) {
            $err = $cp->recordPayment($request, $job, $user);

            return $err === null
                ? redirect()->route('employee.jobs.cp', $job)->with('success', 'Payment recorded successfully.')
                : redirect()->route('employee.jobs.cp', $job)->with('error', $err);
        }

        return redirect()->route('employee.jobs.cp', $job);
    }

    /**
     * @param  object  $jobRow
     */
    private function renderCpView(Request $request, int $jobId, $jobRow, CpJobViewService $cp): View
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

        $split = $cp->loadTimelineSplit($jobId);
        $printQuot = $cp->loadPrintQuotation($jobId);
        $jobInvoices = $cp->loadJobInvoices($jobId);
        $paymentHistory = $cp->loadPaymentHistory($jobInvoices);
        $customerId = isset($jobRow->customer_id) ? (int) $jobRow->customer_id : null;
        $customerStats = $cp->customerStats($customerId > 0 ? $customerId : null);

        $jobArr = json_decode(json_encode($jobRow), true) ?? [];
        $finance = sst_job_finance_from_invoices($jobArr, $jobInvoices);
        $primaryInvoice = $jobInvoices[0] ?? null;
        $taxBreakdown = sst_job_tax_breakdown($jobArr, $primaryInvoice);

        $totalAmount = (float) $finance['total_amount'];
        $amountPaid = (float) $finance['amount_paid'];
        $balance = (float) $finance['balance'];
        $payPct = $totalAmount > 0 ? min(100, (int) round(($amountPaid / $totalAmount) * 100)) : 0;

        $workflow = CpJobViewService::WORKFLOW;
        $wfIdx = array_search((string) ($jobRow->status ?? ''), $workflow, true);
        $wfPct = $wfIdx !== false ? (int) round((($wfIdx + 1) / count($workflow)) * 100) : 0;

        $canEdit = sst_job_can_edit_sheet($role, $empId, $assigned);
        $canCpInvoice = $role !== 'employee' || ! empty(session('can_normal_invoice'));

        $pdfUrl = null;
        $shareUrl = null;
        if ($primaryInvoice !== null && isset($primaryInvoice['id'])) {
            $invId = (int) $primaryInvoice['id'];
            $pdfUrl = InvoiceListController::pdfUrl($invId);
            $shareUrl = url()->route('invoices.public-share', ['invoice' => $invId, 't' => InvoicePdfToken::make($invId)]);
        }

        $waHref = EmployeeDashboard::callHref($jobRow);
        $mobileClean = preg_replace('/\D+/', '', (string) ($jobRow->mobile ?? ''));
        if (strlen($mobileClean) === 12 && str_starts_with($mobileClean, '91')) {
            $mobileClean = substr($mobileClean, 2);
        }
        if (strlen($mobileClean) === 11 && str_starts_with($mobileClean, '0')) {
            $mobileClean = substr($mobileClean, 1);
        }
        $waNumber = strlen($mobileClean) >= 10 ? '91'.$mobileClean : '';

        $flowchatHref = url('/flowchat/#job-'.$jobId);
        $fcThreadId = $cp->flowchatThreadId($jobId);

        $fcUnread = 0;
        if ($fcThreadId > 0) {
            $fcUnread = app(FlowchatEmbedService::class)->unreadCountForEmployee($fcThreadId, (int) $user->id);
        }

        return view('employee.jobs.cp-show', [
            'adminNav' => $adminNav,
            'mobileNavActive' => 'jobs',
            'breadcrumbRootUrl' => $breadcrumbRoot,
            'breadcrumbRootLabel' => $breadcrumbRootLabel,
            'jobsIndexUrl' => $jobsIndexUrl,
            'job' => $jobRow,
            'jobId' => $jobId,
            'proofRows' => $split['proofs'],
            'timelineRows' => $split['timeline'],
            'printQuot' => $printQuot,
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
            'workflow' => $workflow,
            'phaseTags' => CpJobViewService::PHASE_TAGS,
            'allowedStatuses' => CpJobViewService::ALLOWED_STATUSES,
            'canEdit' => $canEdit,
            'canCpInvoice' => $canCpInvoice,
            'pdfUrl' => $pdfUrl,
            'shareUrl' => $shareUrl,
            'waHref' => $waHref,
            'waNumber' => $waNumber,
            'flowchatHref' => $flowchatHref,
            'fcThreadId' => $fcThreadId,
            'fcUnread' => $fcUnread,
            'flowchatEmbedApiUrl' => route('employee.flowchat.embed.api'),
            'flowchatSseUrl' => route('employee.flowchat.embed.sse'),
            'isNew' => $request->boolean('new'),
            'role' => $role,
            'cpInvoiceCreateUrl' => route('invoices.cp.create', ['job_id' => $jobId]),
            'employeeEditUrl' => route('employee.jobs.edit', $jobId),
            'crmCustomerUrl' => $customerId > 0 ? route('crm.customers.show', $customerId) : null,
            'newJobUrl' => route('employee.jobs.create'),
            'flowchatEmbedPlaceholder' => FlowchatEmbedPresentation::inputPlaceholder($role),
        ]);
    }
}
