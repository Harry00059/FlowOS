<?php

use App\Http\Controllers\Account\ChangePasswordController;
use App\Http\Controllers\Admin\CompanySettingsController;
use App\Http\Controllers\Admin\CpRatesController;
use App\Http\Controllers\Admin\CustomersController;
use App\Http\Controllers\Admin\DailyJobApprovalController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\EmployeesController;
use App\Http\Controllers\Admin\ExpensesController;
use App\Http\Controllers\Admin\InvoiceNumbersController;
use App\Http\Controllers\Admin\JobChecklistTemplatesController;
use App\Http\Controllers\Admin\JobsController;
use App\Http\Controllers\Admin\PasswordResetRequestsController;
use App\Http\Controllers\Admin\ReportsController;
use App\Http\Controllers\Api\DashboardAiDigestController;
use App\Http\Controllers\Auth\ForgotPasswordController;
use App\Http\Controllers\Auth\LoginPageController;
use App\Http\Controllers\Auth\LogoutController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CctvItemAutocompleteController;
use App\Http\Controllers\CctvQuotationController;
use App\Http\Controllers\CctvQuotationShareController;
use App\Http\Controllers\CommandSearchController;
use App\Http\Controllers\CpInvoiceController;
use App\Http\Controllers\CpJobViewController;
use App\Http\Controllers\CustomerCrmController;
use App\Http\Controllers\CustomersDirectoryController;
use App\Http\Controllers\CustomerSearchController;
use App\Http\Controllers\Employee\AiAssistController;
use App\Http\Controllers\Employee\CustomersController as EmployeeCustomersController;
use App\Http\Controllers\Employee\DashboardController as EmployeeDashboardController;
use App\Http\Controllers\Employee\ExpensesController as EmployeeMyExpensesController;
use App\Http\Controllers\Employee\InvoiceSoftDeleteController;
use App\Http\Controllers\Employee\JobsController as EmployeeJobsController;
use App\Http\Controllers\FlowChatController;
use App\Http\Controllers\FlowchatEmbedApiController;
use App\Http\Controllers\FlowchatEmbedSseController;
use App\Http\Controllers\FlowCrewOverviewController;
use App\Http\Controllers\FlowOracleController;
use App\Http\Controllers\InvoiceAddAliasController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\InvoiceExportController;
use App\Http\Controllers\InvoiceListController;
use App\Http\Controllers\InvoicePaymentActionController;
use App\Http\Controllers\InvoicePdfController;
use App\Http\Controllers\InvoicePublicShareController;
use App\Http\Controllers\JobAiFinalSummaryController;
use App\Http\Controllers\JobCredentialRevealController;
use App\Http\Controllers\JobViewController;
use App\Http\Controllers\NormalInvoiceController;
use App\Http\Controllers\QuickBillController;
use App\Http\Controllers\UserUiPreferenceController;
use App\Support\AccountantSidebarNav;
use App\Support\HrSidebarNav;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    if (auth()->check()) {
        return redirect()->to(AuthController::dashboardPathForRole(auth()->user()->role));
    }

    return Inertia::render('Welcome', [
        'loginUrl' => route('login'),
        'forgotPasswordUrl' => route('password.request'),
    ]);
})->name('home');

Route::get('/login', LoginPageController::class)->name('login');

Route::get('/forgot-password', [ForgotPasswordController::class, 'create'])->name('password.request');
Route::post('/forgot-password', [ForgotPasswordController::class, 'store'])
    ->middleware('throttle:5,1')
    ->name('password.request.store');

Route::get('/invoices/{invoice}/pdf', InvoicePdfController::class)
    ->whereNumber('invoice')
    ->name('invoices.pdf');

Route::get('/invoices/{invoice}/share', InvoicePublicShareController::class)
    ->whereNumber('invoice')
    ->middleware('throttle:120,1')
    ->name('invoices.public-share');

Route::get('/cctv-quotations/{quotation}/share', CctvQuotationShareController::class)
    ->whereNumber('quotation')
    ->middleware('throttle:120,1')
    ->name('cctv-quotations.public');

/** Legacy query-style URLs (e.g. old share.php?id=&t=) → canonical path share link. */
Route::get('/cctv-quotations/share', function (Request $request) {
    $id = (int) $request->query('id', 0);
    $t = trim((string) $request->query('t', ''));
    if ($id <= 0 || $t === '') {
        return response(
            'Invalid link. Please request a new one from SST Greenchip Solutions.',
            400,
            ['Content-Type' => 'text/plain; charset=UTF-8']
        );
    }

    return redirect()->route('cctv-quotations.public', ['quotation' => $id, 't' => $t]);
})->middleware('throttle:120,1')->name('cctv-quotations.public-legacy');

Route::post('/login', [AuthController::class, 'login'])
    ->middleware('throttle:5,1');

Route::get('/dashboard', function () {
    return redirect(AuthController::dashboardPathForRole(auth()->user()->role));
})->middleware('auth');

Route::middleware(['auth', 'idle', 'approved.device', 'role:admin,employee,accountant'])
    ->get('/flowcrew/overview', [FlowCrewOverviewController::class, 'index'])
    ->name('flowcrew.overview');

Route::middleware(['auth', 'idle', 'approved.device', 'role:admin,employee,accountant'])
    ->get('/flowos/oracle', [FlowOracleController::class, 'show'])
    ->name('flowos.oracle');

Route::middleware(['auth', 'idle', 'approved.device'])->group(function () {
    Route::get('/account/change-password', [ChangePasswordController::class, 'edit'])->name('account.password.edit');
    Route::post('/account/change-password', [ChangePasswordController::class, 'update'])->name('account.password.update');
});

Route::middleware(['auth', 'idle', 'approved.device', 'role:admin,employee,accountant'])
    ->group(function () {
        Route::get('/invoices/cp/create', [CpInvoiceController::class, 'create'])->name('invoices.cp.create');
        Route::post('/invoices/cp', [CpInvoiceController::class, 'store'])->name('invoices.cp.store');
        Route::get('/invoices/cp/today', [CpInvoiceController::class, 'todayForCustomer'])->name('invoices.cp.today');
        Route::get('/invoices/create', [NormalInvoiceController::class, 'create'])->name('invoices.create');
        Route::get('/invoices/add', InvoiceAddAliasController::class)->name('invoices.add');
        Route::post('/invoices', [NormalInvoiceController::class, 'store'])->name('invoices.store');
        Route::post('/invoices/payment-actions', InvoicePaymentActionController::class)->name('invoices.payment-actions');
        Route::get('/invoices/today', [NormalInvoiceController::class, 'todayForCustomer'])->name('invoices.today');
        Route::get('/invoices/export', InvoiceExportController::class)->name('invoices.export');
        Route::get('/invoices/quick-bill', [QuickBillController::class, 'create'])->name('invoices.quick-bill');
        Route::post('/invoices/quick-bill', [QuickBillController::class, 'store'])->name('invoices.quick-bill.store');
        Route::get('/invoices/quick-print/{invoice}', [QuickBillController::class, 'receipt'])
            ->whereNumber('invoice')
            ->name('invoices.quick-print');
        Route::get('/invoices', [InvoiceListController::class, 'index'])->name('invoices.index');
        Route::get('/invoices/{invoice}', [InvoiceController::class, 'show'])->name('invoices.show');
        Route::get('/internal/customers/search', CustomerSearchController::class)->name('customers.search');
        Route::get('/internal/command-search', CommandSearchController::class)->name('command.search');
        Route::get('/internal/ui-preferences', [UserUiPreferenceController::class, 'show'])->name('internal.ui-preferences');
        Route::put('/internal/ui-preferences', [UserUiPreferenceController::class, 'update'])->name('internal.ui-preferences.update');
        Route::post('/internal/dashboard-ai-digest', DashboardAiDigestController::class)
            ->middleware('throttle:24,1')
            ->name('internal.dashboard-ai-digest');
        Route::middleware('cctv')->group(function (): void {
            Route::get('/internal/cctv/item-autocomplete', CctvItemAutocompleteController::class)->name('cctv-quotations.items-autocomplete');
            Route::get('/cctv-quotations', [CctvQuotationController::class, 'index'])->name('cctv-quotations.index');
            Route::get('/cctv-quotations/create', [CctvQuotationController::class, 'create'])->name('cctv-quotations.create');
            Route::post('/cctv-quotations/preview', [CctvQuotationController::class, 'preview'])->name('cctv-quotations.preview');
            Route::post('/cctv-quotations', [CctvQuotationController::class, 'store'])->name('cctv-quotations.store');
            Route::get('/cctv-quotations/{quotation}', [CctvQuotationController::class, 'show'])
                ->whereNumber('quotation')
                ->name('cctv-quotations.show');
        });
        Route::get('/crm/customers/{customer}', [CustomerCrmController::class, 'show'])
            ->whereNumber('customer')
            ->name('crm.customers.show');
        Route::post('/crm/customers/{customer}', [CustomerCrmController::class, 'action'])
            ->whereNumber('customer')
            ->name('crm.customers.action');
        Route::post('/crm/customers/{customer}/contact', [CustomerCrmController::class, 'contactLog'])
            ->whereNumber('customer')
            ->name('crm.customers.contact');
    });

Route::middleware(['auth', 'idle', 'approved.device', 'role:admin'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
        Route::get('/jobs', [JobsController::class, 'index'])->name('jobs.index');
        Route::get('/customers', [CustomersDirectoryController::class, 'index'])->name('customers.index');
        Route::get('/customers/{customer}', [CustomersController::class, 'show'])->name('customers.show')
            ->whereNumber('customer');
        Route::get('/invoices', fn () => redirect()->route('invoices.index', request()->query()))->name('invoices.index');
        Route::get('/reports', [ReportsController::class, 'index'])->name('reports.index');
        Route::get('/expenses', [ExpensesController::class, 'index'])->name('expenses.index');
        Route::post('/expenses/infrastructure', [ExpensesController::class, 'storeInfrastructure'])->name('expenses.infrastructure.store');
        Route::get('/settings', [CompanySettingsController::class, 'index'])->name('settings.index');
        Route::get('/settings/invoice-numbers', [InvoiceNumbersController::class, 'edit'])->name('settings.invoice-numbers.edit');
        Route::post('/settings/invoice-numbers', [InvoiceNumbersController::class, 'update'])->name('settings.invoice-numbers.update');
        Route::get('/settings/{section}', [CompanySettingsController::class, 'show'])
            ->where('section', implode('|', CompanySettingsController::SECTIONS))
            ->name('settings.show');
        Route::post('/settings', [CompanySettingsController::class, 'update'])->name('settings.update');
        Route::get('/cp-rates', [CpRatesController::class, 'edit'])->name('cp-rates.edit');
        Route::post('/cp-rates', [CpRatesController::class, 'update'])->name('cp-rates.update');
        Route::get('/approve-day', [DailyJobApprovalController::class, 'show'])->name('approve-day');
        Route::post('/approve-day', [DailyJobApprovalController::class, 'approveAll'])->name('approve-day.approve');
        Route::get('/checklists', [JobChecklistTemplatesController::class, 'index'])->name('checklists.index');
        Route::post('/checklists', [JobChecklistTemplatesController::class, 'store'])->name('checklists.store');
        Route::post('/checklists/duplicate', [JobChecklistTemplatesController::class, 'duplicate'])->name('checklists.duplicate');
        Route::get('/password-reset-requests', [PasswordResetRequestsController::class, 'index'])->name('password-reset-requests.index');
        Route::post('/password-reset-requests/{passwordResetRequest}/resolve', [PasswordResetRequestsController::class, 'resolve'])
            ->name('password-reset-requests.resolve');
    });

Route::middleware(['auth', 'idle', 'approved.device', 'role:admin,hr'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        Route::get('/employees', [EmployeesController::class, 'index'])->name('employees.index');
        Route::post('/employees', [EmployeesController::class, 'store'])->name('employees.store');
    });

Route::middleware(['auth', 'idle', 'approved.device', 'role:admin,employee'])
    ->prefix('employee')
    ->name('employee.')
    ->group(function () {
        Route::get('/expenses', [EmployeeMyExpensesController::class, 'index'])->name('expenses.index');
        Route::post('/expenses', [EmployeeMyExpensesController::class, 'store'])->name('expenses.store');
    });

Route::middleware(['auth', 'idle', 'approved.device', 'role:admin,employee,accountant'])
    ->prefix('employee')
    ->name('employee.')
    ->group(function (): void {
        Route::get('/jobs/{job}/cp', [CpJobViewController::class, 'show'])
            ->whereNumber('job')
            ->name('jobs.cp');
        Route::post('/jobs/{job}/cp', [CpJobViewController::class, 'store'])
            ->whereNumber('job')
            ->name('jobs.cp.store');
        Route::get('/jobs/{job}', [JobViewController::class, 'show'])
            ->whereNumber('job')
            ->name('jobs.show');
        Route::post('/jobs/{job}/view', [JobViewController::class, 'store'])
            ->whereNumber('job')
            ->name('jobs.view.store');
        Route::get('/jobs/{job}/credentials/reveal', JobCredentialRevealController::class)
            ->whereNumber('job')
            ->name('jobs.credentials.reveal');
        Route::post('/jobs/{job}/ai-final-summary', JobAiFinalSummaryController::class)
            ->whereNumber('job')
            ->name('jobs.ai-final-summary');
        Route::post('/internal/flowchat/embed', FlowchatEmbedApiController::class)->name('flowchat.embed.api');
        Route::get('/internal/flowchat/stream', FlowchatEmbedSseController::class)->name('flowchat.embed.sse');
        Route::post('/flowchat/command', [FlowChatController::class, 'handle'])->name('flowchat.command');
        Route::post('/jobs/{job}/smart-notes', [EmployeeJobsController::class, 'storeSmartNote'])
            ->whereNumber('job')
            ->name('jobs.smart-notes.store');
        Route::post('/jobs/{job}/smart-notes/{note}/resolve', [EmployeeJobsController::class, 'resolveSmartNote'])
            ->whereNumber('job')
            ->whereNumber('note')
            ->name('jobs.smart-notes.resolve');
    });

Route::middleware(['auth', 'idle', 'approved.device', 'role:employee'])
    ->prefix('employee')
    ->name('employee.')
    ->group(function () {
        Route::get('/', [EmployeeDashboardController::class, 'index'])->name('dashboard');
        Route::get('/jobs/add', [EmployeeJobsController::class, 'addRedirect'])->name('jobs.add');
        Route::get('/jobs/create', [EmployeeJobsController::class, 'create'])->name('jobs.create');
        Route::post('/jobs', [EmployeeJobsController::class, 'store'])->name('jobs.store');
        Route::get('/jobs', [EmployeeJobsController::class, 'index'])->name('jobs.index');
        Route::get('/jobs/{job}/edit', [EmployeeJobsController::class, 'edit'])
            ->whereNumber('job')
            ->name('jobs.edit');
        Route::post('/jobs/{job}/edit', [EmployeeJobsController::class, 'update'])
            ->whereNumber('job')
            ->name('jobs.update');
        Route::post('/ai/quick-tips', [AiAssistController::class, 'quickTips'])->name('ai.quick-tips');
        Route::post('/ai/job-summary', [AiAssistController::class, 'jobSummary'])->name('ai.job-summary');
        Route::post('/ai/suggestions', [AiAssistController::class, 'suggestions'])->name('ai.suggestions');
        Route::post('/ai/voice-transcribe', [AiAssistController::class, 'voiceTranscribe'])->name('ai.voice-transcribe');
        Route::post('/ai/job-description', [AiAssistController::class, 'jobDescription'])->name('ai.job-description');
        Route::post('/ai/smart-note', [AiAssistController::class, 'smartNoteSuggest'])->name('ai.smart-note');
        Route::get('/customers', [CustomersDirectoryController::class, 'index'])->name('customers.index');
        Route::get('/customers/add', [EmployeeCustomersController::class, 'addRedirect'])->name('customers.add');
        Route::get('/customers/create', [EmployeeCustomersController::class, 'create'])->name('customers.create');
        Route::post('/customers', [EmployeeCustomersController::class, 'store'])->name('customers.store');
        Route::get('/customers/{customer}/edit', [EmployeeCustomersController::class, 'edit'])
            ->whereNumber('customer')
            ->name('customers.edit');
        Route::put('/customers/{customer}', [EmployeeCustomersController::class, 'update'])
            ->whereNumber('customer')
            ->name('customers.update');
        Route::post('/invoices/{invoice}/soft-delete', InvoiceSoftDeleteController::class)
            ->whereNumber('invoice')
            ->name('invoices.soft-delete');
    });

Route::middleware(['auth', 'idle', 'approved.device', 'role:accountant'])
    ->prefix('accountant')
    ->name('accountant.')
    ->group(function () {
        Route::get('/', function () {
            return Inertia::render('Accountant/Dashboard', [
                'shellNav' => AccountantSidebarNav::items('dashboard'),
                'mobileNavActive' => 'dashboard',
            ]);
        })->name('dashboard');
        Route::get('/customers', [CustomersDirectoryController::class, 'index'])->name('customers.index');
    });

Route::middleware(['auth', 'idle', 'approved.device', 'role:hr'])
    ->prefix('hr')
    ->name('hr.')
    ->group(function () {
        Route::get('/', function () {
            return Inertia::render('Hr/Dashboard', [
                'shellNav' => HrSidebarNav::items('dashboard'),
                'mobileNavActive' => 'dashboard',
            ]);
        })->name('dashboard');
    });

Route::post('/logout', LogoutController::class)
    ->middleware('auth')
    ->name('logout');
