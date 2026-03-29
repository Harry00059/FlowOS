<?php

declare(strict_types=1);

namespace App\Services;

use App\Helpers\ApiResponse;
use App\Support\AccountantSidebarNav;
use App\Support\AdminSidebarNav;
use App\Support\CustomerSearchUrlTemplates;
use App\Support\CustomerValidation;
use App\Support\EmployeeSidebarNav;
use App\Support\InertiaProps;
use App\Support\WhatsAppNumber;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\Response;

class CustomerService
{
    private const ATTACH_MAX_BYTES = 8388608;

    /** @var list<string> */
    private const ATTACH_EXTENSIONS = ['pdf', 'jpg', 'jpeg', 'png', 'webp', 'gif', 'doc', 'docx', 'xls', 'xlsx', 'txt'];

    /** @var array<int, array{code: string, label: string, color: string, bg: string}> */
    private const DIV_META = [
        1 => ['code' => 'GC', 'label' => 'SST Greenchip Solutions', 'color' => '#FFEE32', 'bg' => 'rgba(255,238,50,.15)'],
        2 => ['code' => 'CP', 'label' => 'SST Cards & Printers', 'color' => '#7C3AED', 'bg' => 'rgba(124,58,237,.15)'],
        3 => ['code' => 'DC', 'label' => 'Digital Copier Centre', 'color' => '#059669', 'bg' => 'rgba(5,150,105,.15)'],
        4 => ['code' => 'AU', 'label' => 'Automation', 'color' => '#D97706', 'bg' => 'rgba(217,119,6,.15)'],
    ];

    /**
     * Division catalog for customer directory (code-keyed).
     *
     * @return array<string, array{label: string, color: string, bg: string, id: int, chip_slug: string}>
     */
    public static function divisionDirectoryMetaByCode(): array
    {
        $out = [];
        foreach (self::DIV_META as $id => $row) {
            $code = $row['code'];
            $out[$code] = [
                'label' => $row['label'],
                'color' => $row['color'],
                'bg' => $row['bg'],
                'id' => (int) $id,
                'chip_slug' => strtolower($code),
            ];
        }

        return $out;
    }

    /**
     * @param  array{all_total: int, active_cust: int, new_this_month: int}  $stats
     * @return array{all_total: string, active_cust: string, new_this_month: string}
     */
    public static function customersDirectoryStatsFormatted(array $stats): array
    {
        return [
            'all_total' => number_format($stats['all_total']),
            'active_cust' => number_format($stats['active_cust']),
            'new_this_month' => number_format($stats['new_this_month']),
        ];
    }

    /**
     * @param  array{all_total: int, active_cust: int, new_this_month: int}  $stats
     */
    public static function customersDirectoryHeaderSubtitle(array $stats): string
    {
        return number_format($stats['all_total']).' total customers';
    }

    public static function customersDirectorySearchPillDisplay(string $search): string
    {
        return Str::limit($search, 32);
    }

    /**
     * @return array{
     *     showEmployeeAddCustomerButton: bool,
     *     showAdminCustomerTableActions: bool,
     *     showEmployeeEmptyStateAddCustomer: bool
     * }
     */
    public static function customersDirectoryUiFlags(string $role): array
    {
        return [
            'showEmployeeAddCustomerButton' => $role === 'employee',
            'showAdminCustomerTableActions' => $role === 'admin',
            'showEmployeeEmptyStateAddCustomer' => $role === 'employee',
        ];
    }

    /**
     * @param  array<int, string>  $idToCode
     * @param  array<string, array<string, mixed>>  $divMeta
     * @return array<string, mixed>
     */
    public static function presentCustomersDirectoryRow(object $c, string $role, array $idToCode, array $divMeta): array
    {
        $id = (int) $c->id;
        $divCode = $idToCode[(int) ($c->division_id ?? 0)] ?? '';
        $lastJob = ! empty($c->last_job_date)
            ? Carbon::parse($c->last_job_date)->format('d M Y')
            : '—';
        $jc = (int) ($c->job_count ?? 0);
        $aj = (int) ($c->active_jobs ?? 0);

        $telHref = null;
        if (! empty($c->mobile)) {
            $telHref = 'tel:'.preg_replace('/\s+/', '', (string) $c->mobile);
        }

        $divPillStyle = null;
        if ($divCode !== '' && isset($divMeta[$divCode]) && is_array($divMeta[$divCode])) {
            $m = $divMeta[$divCode];
            $color = (string) ($m['color'] ?? '');
            $divPillStyle = 'background:'.($m['bg'] ?? '').';color:'.$color.';border-color:'.$color.'44;';
        }

        return [
            'div_code' => $divCode,
            'last_job_label' => $lastJob,
            'job_count' => $jc,
            'active_jobs' => $aj,
            'has_active' => $aj > 0,
            'job_plural' => $jc !== 1,
            'row_nav_url' => $role === 'admin' ? route('admin.customers.show', $id) : route('crm.customers.show', $id),
            'crm_url' => route('crm.customers.show', $id),
            'admin_profile_url' => route('admin.customers.show', $id),
            'job_create_url' => route('employee.jobs.create', [
                'customer_id' => $id,
                'customer_name' => $c->name ?? '',
            ]),
            'wa_path' => ! empty($c->mobile) ? WhatsAppNumber::forUrl((string) $c->mobile) : '',
            'tel_href' => $telHref,
            'div_pill_style' => $divPillStyle,
        ];
    }

    public function showCrm(Request $request, int $customer): InertiaResponse|RedirectResponse
    {
        if (! Schema::hasTable('customers')) {
            return $this->redirectCustomersHome($request->user()->role);
        }

        $row = $this->findCustomerForCrm($customer);

        if ($row === null) {
            return $this->redirectCustomersHome($request->user()->role)
                ->with('error', 'Customer not found.');
        }

        $role = (string) ($request->user()->role ?? '');
        $shell = $this->shellForRole($role);
        $shell['shellNav'] = match ($role) {
            'admin' => AdminSidebarNav::items('customers'),
            'accountant' => AccountantSidebarNav::items('customers'),
            default => EmployeeSidebarNav::items('customers-directory'),
        };
        unset($shell['adminNav']);

        $analytics = $this->crmAnalyticsAndRelations($customer, $row, $role);
        $invTotal = (float) ($analytics['invTotal'] ?? 0);
        $totalJobAmount = (float) ($analytics['totalJobAmount'] ?? 0);

        $analytics['crmHeavy'] = Inertia::defer(function () use ($customer, $row, $role, $invTotal, $totalJobAmount) {
            return $this->crmHeavyPayload($customer, $row, $role, $invTotal, $totalJobAmount);
        }, 'crm');

        $payload = array_merge($shell, [
            'role' => $request->user()->role,
            'customerId' => $customer,
            'customer' => $row,
            'crmActionUrl' => route('crm.customers.action', $customer),
            'contactLogUrl' => route('crm.customers.contact', $customer),
        ], $analytics);

        return Inertia::render('Crm/Customers/Show', $payload);
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    public function handleCrmAction(Request $request, int $customer, array $validated): RedirectResponse
    {
        if (! Schema::hasTable('customers')) {
            return redirect()->back()->with('error', 'Customers table unavailable.');
        }

        if ($this->findCustomerForCrm($customer) === null) {
            return $this->redirectCustomersHome($request->user()->role)
                ->with('error', 'Customer not found.');
        }

        $action = (string) ($validated['action'] ?? '');

        return match ($action) {
            'save_internal_notes' => $this->saveInternalNotes($customer, trim((string) ($validated['internal_notes'] ?? ''))),
            'upload_attachment' => $this->uploadAttachment($request, $customer),
            'delete_attachment' => $this->deleteAttachment($customer, (int) ($validated['attachment_id'] ?? 0)),
            default => redirect()->back()->with('error', 'Invalid action.'),
        };
    }

    /**
     * @param  array{channel: string}  $validated
     */
    public function contactLog(Request $request, int $customer, array $validated): Response
    {
        if (! Schema::hasTable('customer_contact_log')) {
            return ApiResponse::success([], 'OK.');
        }

        if ($this->findCustomerForCrm($customer) === null) {
            return ApiResponse::error('Not found.', 404);
        }

        $channel = strtolower(trim((string) $validated['channel']));

        try {
            DB::table('customer_contact_log')->insert([
                'customer_id' => $customer,
                'employee_id' => (int) $request->user()->id,
                'channel' => $channel,
                'note' => null,
                'created_at' => now(),
            ]);
        } catch (\Throwable) {
            //
        }

        return ApiResponse::success([], 'Contact logged.');
    }

    private function saveInternalNotes(int $customer, string $notes): RedirectResponse
    {
        if (! Schema::hasColumn('customers', 'internal_notes')) {
            return redirect()->back()->with('error', 'Internal notes column is not available.');
        }

        try {
            $q = DB::table('customers')->where('id', $customer);
            if (Schema::hasColumn('customers', 'status')) {
                $q->where('status', '!=', 'deleted');
            }
            $q->update([
                'internal_notes' => $notes,
            ]);
        } catch (\Throwable) {
            return redirect()->back()->with('error', 'Could not save team notes.');
        }

        return redirect()->route('crm.customers.show', $customer)->with('crm_flash', 'Team notes saved.');
    }

    private function uploadAttachment(Request $request, int $customer): RedirectResponse
    {
        if (! Schema::hasTable('customer_attachments')) {
            return redirect()->back()->with('error', 'Attachments are not configured.');
        }

        $file = $request->file('crm_file');

        if ($file === null || ! $file->isValid()) {
            return redirect()->back()->with('error', 'Upload failed.');
        }

        if ($file->getSize() > self::ATTACH_MAX_BYTES) {
            return redirect()->back()->with('error', 'File too large (max 8 MB).');
        }

        $ext = strtolower($file->getClientOriginalExtension() ?: '');
        if (! in_array($ext, self::ATTACH_EXTENSIONS, true)) {
            return redirect()->back()->with('error', 'File type not allowed.');
        }

        $safe = 'c'.$customer.'_'.bin2hex(random_bytes(6)).'.'.$ext;
        $relativeDir = 'uploads/customers/'.$customer;
        $dir = public_path($relativeDir);

        if (! is_dir($dir) && ! mkdir($dir, 0755, true) && ! is_dir($dir)) {
            return redirect()->back()->with('error', 'Could not create upload directory.');
        }

        $relativePath = $relativeDir.'/'.$safe;
        $dest = public_path($relativePath);

        try {
            $file->move(dirname($dest), basename($dest));
        } catch (\Throwable) {
            return redirect()->back()->with('error', 'Upload failed.');
        }

        $mime = 'application/octet-stream';
        if (is_file($dest) && function_exists('finfo_open')) {
            $fi = finfo_open(FILEINFO_MIME_TYPE);
            if ($fi) {
                $detected = finfo_file($fi, $dest) ?: null;
                finfo_close($fi);
                if (is_string($detected)) {
                    $mime = $detected;
                }
            }
        }

        $origName = mb_substr($file->getClientOriginalName(), 0, 240);

        try {
            $payload = [
                'customer_id' => $customer,
                'filename' => $origName,
                'stored_path' => $relativePath,
                'mime' => $mime,
                'size_bytes' => (int) $file->getSize(),
                'uploaded_by' => (int) $request->user()->id,
            ];
            if (Schema::hasColumn('customer_attachments', 'created_at')) {
                $payload['created_at'] = now();
            }
            if (Schema::hasColumn('customer_attachments', 'updated_at')) {
                $payload['updated_at'] = now();
            }
            DB::table('customer_attachments')->insert($payload);
        } catch (\Throwable) {
            @unlink($dest);

            return redirect()->back()->with('error', 'Could not record attachment.');
        }

        return redirect()->route('crm.customers.show', $customer)->with('crm_flash', 'File uploaded.');
    }

    private function deleteAttachment(int $customer, int $aid): RedirectResponse
    {
        if (! Schema::hasTable('customer_attachments')) {
            return redirect()->back();
        }

        if ($aid <= 0) {
            return redirect()->back();
        }

        $row = DB::table('customer_attachments')->where('id', $aid)->where('customer_id', $customer)->first();

        if ($row === null) {
            return redirect()->route('crm.customers.show', $customer);
        }

        try {
            DB::table('customer_attachments')->where('id', $aid)->where('customer_id', $customer)->delete();
        } catch (\Throwable) {
            return redirect()->back()->with('error', 'Could not remove attachment.');
        }

        $full = public_path((string) $row->stored_path);
        if (is_file($full)) {
            @unlink($full);
        }

        return redirect()->route('crm.customers.show', $customer)->with('crm_flash', 'Attachment removed.');
    }

    private function findCustomerForCrm(int $id): ?object
    {
        $q = DB::table('customers')->where('id', $id);

        if (Schema::hasColumn('customers', 'status')) {
            $q->where('status', '!=', 'deleted');
        }

        $row = $q->first();

        return $row ?: null;
    }

    /**
     * @return array<string, mixed>
     */
    private function shellForRole(string $role): array
    {
        return match ($role) {
            'admin' => [
                'adminNav' => AdminSidebarNav::items('customers'),
                'mobileNavActive' => 'customers',
            ],
            'accountant' => [
                'adminNav' => AccountantSidebarNav::items('customers'),
                'mobileNavActive' => 'customers',
            ],
            default => [
                'adminNav' => EmployeeSidebarNav::items('customers'),
                'mobileNavActive' => 'customers-directory',
            ],
        };
    }

    private function redirectCustomersHome(string $role): RedirectResponse
    {
        return match ($role) {
            'admin' => redirect()->route('admin.customers.index'),
            'accountant' => redirect()->route('accountant.dashboard'),
            default => redirect()->route('employee.customers.create'),
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function crmAnalyticsAndRelations(int $customerId, object $customer, string $role): array
    {
        $divId = (int) ($customer->division_id ?? 0);
        $div = self::DIV_META[$divId] ?? null;

        $jobRows = $this->crmJobRowsForKpis($customerId);
        $totalJobs = $jobRows->count();
        $activeJobs = $jobRows->where('status', 'In Progress')->count();
        $doneJobs = $jobRows->whereIn('status', ['Completed', 'Delivered'])->count();
        $totalJobAmount = $jobRows->sum(fn ($j) => (float) ($j->total_amount ?? 0));

        $ym = now()->format('Y-m');
        $prevYm = now()->subMonth()->format('Y-m');
        $jobsThisMonth = $jobRows->filter(function ($j) use ($ym) {
            $t = $j->start_time ?? $j->created_at ?? null;

            return $t && str_starts_with((string) $t, $ym);
        })->count();
        $jobsPrevMonth = $jobRows->filter(function ($j) use ($prevYm) {
            $t = $j->start_time ?? $j->created_at ?? null;

            return $t && str_starts_with((string) $t, $prevYm);
        })->count();
        $jobTrend = $jobsThisMonth - $jobsPrevMonth;

        $lastJobTs = null;
        foreach ($jobRows as $j) {
            $t = strtotime((string) ($j->start_time ?? $j->created_at ?? '')) ?: null;
            if ($t && ($lastJobTs === null || $t > $lastJobTs)) {
                $lastJobTs = $t;
            }
        }
        $daysSinceJob = $lastJobTs !== null ? (int) floor((time() - $lastJobTs) / 86400) : null;

        $inv = $this->invoiceAggregates($customerId);
        $invoiceCount = $inv['count'];
        $invTotal = $inv['inv_total'];
        $invPaid = $inv['paid_sum'];
        $outstanding = $inv['bal_sum'];

        $aov = $invoiceCount > 0 ? ($invTotal / $invoiceCount) : ($totalJobs > 0 ? ($totalJobAmount / $totalJobs) : 0.0);
        $paySpeed = $this->paySpeedDays($customerId);

        [$isTop10, $maxRev] = $this->topTierRevenueMeta($invTotal);

        $maxJobsAll = $this->crmMaxJobCountPerCustomer();

        $revScore = min(35, (int) round(($invTotal / max($maxRev, 1)) * 35));
        $freqScore = min(35, (int) round(($totalJobs / $maxJobsAll) * 35));
        if ($daysSinceJob === null) {
            $recScore = 0;
        } elseif ($daysSinceJob <= 30) {
            $recScore = 30;
        } elseif ($daysSinceJob <= 90) {
            $recScore = 20;
        } elseif ($daysSinceJob <= 180) {
            $recScore = 10;
        } else {
            $recScore = 4;
        }
        $valueScore = min(100, $revScore + $freqScore + $recScore);

        [$crmStatus, $crmStatusLabel] = $this->crmStatusLabels($totalJobs, $daysSinceJob);

        $loyaltyBadge = '';
        if ($isTop10 && $invTotal > 0) {
            $loyaltyBadge = 'Top tier by revenue';
        } elseif ($totalJobs >= 5 && ($daysSinceJob === null || $daysSinceJob <= 120)) {
            $loyaltyBadge = 'Regular client';
        } elseif ($totalJobs >= 1) {
            $loyaltyBadge = 'Repeat customer';
        }

        $custSinceTs = strtotime((string) ($customer->created_at ?? 'now')) ?: time();
        $isNewProfile = (time() - $custSinceTs) < 90 * 86400 && $totalJobs <= 1;
        $typeBadge = $isNewProfile ? 'New' : ($isTop10 ? 'VIP' : 'Regular');

        $lastInvTs = $this->lastTimestamp('invoices', $customerId);
        $lastPayTs = $this->lastPaymentTimestamp($customerId);
        $lastContactTs = $this->lastContactTimestamp($customerId);

        $actCandidates = array_values(array_filter(
            [$lastJobTs, $lastInvTs, $lastPayTs, $lastContactTs],
            fn ($x) => $x !== null && $x > 0
        ));
        $activityTs = $actCandidates !== [] ? max($actCandidates) : null;
        $daysSinceActivity = $activityTs !== null ? (int) floor((time() - $activityTs) / 86400) : null;

        $mapsQuery = trim((string) (($customer->area ?? '').' '.($customer->address ?? '')));
        $mapsUrl = $mapsQuery !== ''
            ? 'https://www.google.com/maps/search/?api=1&query='.rawurlencode($mapsQuery)
            : '';

        $urls = $this->crmUrls($role, $customerId, (string) ($customer->name ?? ''));

        $name = (string) ($customer->name ?? '');
        $parts = $name === '' ? [] : array_values(array_filter(preg_split('/\s+/u', trim($name)) ?: []));
        $initials = $name !== '' ? mb_strtoupper(mb_substr($name, 0, 1)) : '?';
        if (count($parts) >= 2) {
            $initials = mb_strtoupper(mb_substr($parts[0], 0, 1).mb_substr($parts[count($parts) - 1], 0, 1));
        }
        $avatarColor = is_array($div) ? ($div['color'] ?? '#FFEE32') : '#FFEE32';
        $statusChipClass = match ($crmStatus) {
            'new' => 'p-chip--status-new',
            'idle' => 'p-chip--status-idle',
            'risk' => 'p-chip--status-risk',
            default => 'p-chip--status-active',
        };
        $customerWhatsappHref = ! empty($customer->mobile)
            ? 'https://wa.me/'.WhatsAppNumber::forUrl((string) $customer->mobile)
            : null;

        return [
            'div' => $div,
            'name' => $name,
            'initials' => $initials,
            'avatarColor' => $avatarColor,
            'statusChipClass' => $statusChipClass,
            'customerWhatsappHref' => $customerWhatsappHref,
            'totalJobs' => $totalJobs,
            'activeJobs' => $activeJobs,
            'doneJobs' => $doneJobs,
            'totalJobAmount' => $totalJobAmount,
            'jobsThisMonth' => $jobsThisMonth,
            'jobsPrevMonth' => $jobsPrevMonth,
            'jobTrend' => $jobTrend,
            'lastJobTs' => $lastJobTs,
            'daysSinceJob' => $daysSinceJob,
            'invoiceCount' => $invoiceCount,
            'invTotal' => $invTotal,
            'invPaid' => $invPaid,
            'outstanding' => $outstanding,
            'aov' => $aov,
            'paySpeed' => $paySpeed,
            'isTop10' => $isTop10,
            'valueScore' => $valueScore,
            'crmStatus' => $crmStatus,
            'crmStatusLabel' => $crmStatusLabel,
            'loyaltyBadge' => $loyaltyBadge,
            'typeBadge' => $typeBadge,
            'daysSinceActivity' => $daysSinceActivity,
            'mapsUrl' => $mapsUrl,
            'crmUrls' => $urls,
        ];
    }

    /**
     * Deferred CRM payload (second Inertia request, group "crm"): full job timeline + files + log + admin profit.
     *
     * @return array{jobTimelineItems: list<array<string, mixed>>, attachments: list<object>, contactLog: list<object>, adminProfit: array<string, mixed>|null}
     */
    private function crmHeavyPayload(int $customerId, object $customer, string $role, float $invTotal, float $totalJobAmount): array
    {
        $jobs = $this->loadJobs($customerId);
        $name = (string) ($customer->name ?? '');
        $invoicesByJob = $this->invoicesByJob($customerId);
        $jobIdList = $jobs->pluck('id')->map(fn ($id) => (int) $id)->unique()->values()->all();
        $itemsByJob = $this->invoiceItemsByJobForJobs($customerId, $jobIdList);
        $statusMap = $this->jobStatusMap();
        $jobTimelineItems = $this->buildJobTimelineItems($jobs, $role, $customerId, $name, $invoicesByJob, $itemsByJob, $statusMap);

        return [
            'jobTimelineItems' => $jobTimelineItems,
            'attachments' => $this->loadAttachments($customerId),
            'contactLog' => $this->loadContactLog($customerId),
            'adminProfit' => $role === 'admin' ? $this->adminProfit($customerId, $totalJobAmount, $invTotal) : null,
        ];
    }

    /**
     * Minimal job rows for CRM KPIs (no employee join) — faster initial paint than {@see loadJobs()}.
     *
     * @return Collection<int, object>
     */
    private function crmJobRowsForKpis(int $customerId): Collection
    {
        if (! Schema::hasTable('jobs')) {
            return collect();
        }

        $q = DB::table('jobs')->where('customer_id', $customerId)
            ->select(['id', 'status', 'total_amount', 'start_time', 'created_at']);

        if (Schema::hasColumn('jobs', 'start_time')) {
            $q->orderByDesc('start_time');
        }
        $q->orderByDesc('id');

        return $q->get();
    }

    /**
     * @param  array<int, object>  $invoicesByJob
     * @param  array<int, list<object>>  $itemsByJob
     * @param  array<string, array{color: string, bg: string, dot: bool}>  $statusMap
     * @return list<array{job: object, jid: int, status: array{color: string, bg: string, dot: bool}, open_url: string, repeat_url: ?string, invoice: ?object, invoice_href: ?string, lines: list<object>, job_date_label: string, description_snippet: string, amount_display: ?string}>
     */
    private function buildJobTimelineItems(
        Collection $jobs,
        string $role,
        int $customerId,
        string $customerName,
        array $invoicesByJob,
        array $itemsByJob,
        array $statusMap,
    ): array {
        $items = [];
        $canRepeat = $role === 'employee';
        foreach ($jobs as $j) {
            $jid = (int) $j->id;
            $inv = $invoicesByJob[$jid] ?? null;
            $lines = $itemsByJob[$jid] ?? [];
            $st = $statusMap[(string) ($j->status ?? '')] ?? ['color' => '#6B7280', 'bg' => 'rgba(107,114,128,.15)', 'dot' => false];
            $openUrl = $role === 'admin'
                ? route('admin.jobs.index', ['q' => $j->job_number ?? ''])
                : route('employee.jobs.show', $jid);
            $repeatUrl = $canRepeat
                ? route('employee.jobs.create', [
                    'customer_id' => $customerId,
                    'customer_name' => $customerName,
                    'clone_from' => $jid,
                ])
                : null;
            $invHref = $inv !== null && isset($inv->invoice_list_href) ? (string) $inv->invoice_list_href : null;
            $amt = (float) ($j->total_amount ?? 0);
            $ts = ! empty($j->start_time) ? $j->start_time : $j->created_at;
            $items[] = [
                'job' => $j,
                'jid' => $jid,
                'status' => $st,
                'open_url' => $openUrl,
                'repeat_url' => $repeatUrl,
                'invoice' => $inv,
                'invoice_href' => $invHref,
                'lines' => $lines,
                'job_date_label' => $ts ? Carbon::parse($ts)->format('d M Y') : '—',
                'description_snippet' => ! empty($j->description) ? Str::limit((string) $j->description, 80) : '',
                'amount_display' => $amt > 0 ? '₹'.number_format($amt, 0) : null,
            ];
        }

        return $items;
    }

    private function contactChannelClass(string $ch): string
    {
        return match ($ch) {
            'call' => 'crm-log-channel--call',
            'whatsapp' => 'crm-log-channel--whatsapp',
            'email' => 'crm-log-channel--email',
            'visit' => 'crm-log-channel--visit',
            default => 'crm-log-channel--default',
        };
    }

    private function contactChannelLabel(string $ch): string
    {
        return match ($ch) {
            'call' => 'Call',
            'whatsapp' => 'WhatsApp',
            'email' => 'Email',
            'visit' => 'Visit',
            'other' => 'Other',
            default => $ch !== '' ? ucfirst($ch) : '—',
        };
    }

    /**
     * @return Collection<int, object>
     */
    private function loadJobs(int $customerId): Collection
    {
        if (! Schema::hasTable('jobs')) {
            return collect();
        }

        $q = DB::table('jobs as j')
            ->leftJoin('employees as e', 'e.id', '=', 'j.assigned_to')
            ->where('j.customer_id', $customerId)
            ->select('j.*', 'e.name as assigned_name');

        if (Schema::hasColumn('jobs', 'start_time')) {
            $q->orderByDesc('j.start_time');
        }
        $q->orderByDesc('j.id');

        return $q->get();
    }

    /**
     * @return array{count: int, inv_total: float, paid_sum: float, bal_sum: float}
     */
    private function invoiceAggregates(int $customerId): array
    {
        $empty = ['count' => 0, 'inv_total' => 0.0, 'paid_sum' => 0.0, 'bal_sum' => 0.0];

        if (! Schema::hasTable('invoices') || ! Schema::hasColumn('invoices', 'customer_id')) {
            return $empty;
        }

        try {
            $finalCol = Schema::hasColumn('invoices', 'final_total') ? 'final_total' : (Schema::hasColumn('invoices', 'total') ? 'total' : null);
            if ($finalCol === null) {
                return $empty;
            }
            $paidCol = Schema::hasColumn('invoices', 'amount_paid') ? 'amount_paid' : null;
            $balCol = Schema::hasColumn('invoices', 'balance') ? 'balance' : null;

            $paidExpr = $paidCol !== null ? 'COALESCE(SUM(`'.$paidCol.'`),0)' : '0';
            $balExpr = $balCol !== null ? 'COALESCE(SUM(`'.$balCol.'`),0)' : '0';

            $row = DB::table('invoices')
                ->where('customer_id', $customerId)
                ->selectRaw('COUNT(*) AS cnt')
                ->selectRaw('COALESCE(SUM(`'.$finalCol.'`),0) AS inv_total')
                ->selectRaw($paidExpr.' AS paid_sum')
                ->selectRaw($balExpr.' AS bal_sum')
                ->first();

            if ($row === null) {
                return $empty;
            }

            return [
                'count' => (int) ($row->cnt ?? 0),
                'inv_total' => (float) ($row->inv_total ?? 0),
                'paid_sum' => (float) ($row->paid_sum ?? 0),
                'bal_sum' => (float) ($row->bal_sum ?? 0),
            ];
        } catch (\Throwable) {
            return $empty;
        }
    }

    private function paySpeedDays(int $customerId): ?float
    {
        if (! Schema::hasTable('invoices') || ! Schema::hasTable('payments')) {
            return null;
        }

        try {
            $row = DB::selectOne(
                'SELECT AVG(d) AS avg_days FROM (
                    SELECT DATEDIFF(MIN(p.created_at), i.created_at) AS d
                    FROM invoices i
                    INNER JOIN payments p ON p.invoice_id = i.id
                    WHERE i.customer_id = ?
                    GROUP BY i.id
                ) x',
                [$customerId]
            );

            if ($row === null || $row->avg_days === null) {
                return null;
            }

            return round((float) $row->avg_days, 1);
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Max job count for any single customer (for CRM value score). One aggregate query — no full table into PHP.
     */
    private function crmMaxJobCountPerCustomer(): int
    {
        if (! Schema::hasTable('jobs')) {
            return 1;
        }

        try {
            $row = DB::selectOne(
                'SELECT MAX(cnt) AS m FROM (SELECT COUNT(*) AS cnt FROM jobs GROUP BY customer_id) x'
            );
            $m = (int) ($row->m ?? 0);

            return max(1, $m);
        } catch (\Throwable) {
            return 1;
        }
    }

    /**
     * Top-decile revenue flag + max customer revenue for scoring — fixed small number of SQL round-trips, no pluck-all.
     *
     * @return array{0: bool, 1: float}
     */
    private function topTierRevenueMeta(float $invTotal): array
    {
        $maxRev = 1.0;
        $isTop10 = false;

        if (! Schema::hasTable('invoices') || ! Schema::hasColumn('invoices', 'final_total') || ! Schema::hasColumn('invoices', 'customer_id')) {
            return [$isTop10, $maxRev];
        }

        try {
            $maxRow = DB::selectOne(
                'SELECT MAX(rev) AS m FROM (
                    SELECT SUM(final_total) AS rev FROM invoices GROUP BY customer_id HAVING SUM(final_total) > 0
                ) t'
            );
            $maxRev = max(1.0, (float) ($maxRow->m ?? 1.0));

            $countRow = DB::selectOne(
                'SELECT COUNT(*) AS n FROM (
                    SELECT customer_id FROM invoices GROUP BY customer_id HAVING SUM(final_total) > 0
                ) c'
            );
            $n = (int) ($countRow->n ?? 0);

            if ($n >= 5 && $invTotal > 0) {
                $offset = max(0, (int) ceil($n * 0.1) - 1);
                $threshRow = DB::selectOne(
                    'SELECT rev FROM (
                        SELECT SUM(final_total) AS rev FROM invoices GROUP BY customer_id HAVING SUM(final_total) > 0
                    ) x ORDER BY rev DESC LIMIT 1 OFFSET ?',
                    [$offset]
                );
                $threshold = (float) ($threshRow->rev ?? 0);
                $isTop10 = $invTotal >= $threshold;
            }
        } catch (\Throwable) {
            //
        }

        return [$isTop10, $maxRev];
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function crmStatusLabels(int $totalJobs, ?int $daysSinceJob): array
    {
        if ($totalJobs === 0) {
            return ['new', 'New — no jobs yet'];
        }

        if ($daysSinceJob !== null && $daysSinceJob >= 180) {
            return ['risk', 'Re-engage — 180+ days since last job'];
        }

        if ($daysSinceJob !== null && $daysSinceJob >= 60) {
            return ['idle', 'Quiet — no recent jobs'];
        }

        return ['active', 'Active'];
    }

    private function lastTimestamp(string $table, int $customerId): ?int
    {
        if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'customer_id') || ! Schema::hasColumn($table, 'created_at')) {
            return null;
        }

        try {
            $m = DB::table($table)->where('customer_id', $customerId)->max('created_at');

            return $m ? strtotime((string) $m) : null;
        } catch (\Throwable) {
            return null;
        }
    }

    private function lastPaymentTimestamp(int $customerId): ?int
    {
        if (! Schema::hasTable('payments') || ! Schema::hasTable('invoices')) {
            return null;
        }

        try {
            $m = DB::table('payments as p')
                ->join('invoices as i', 'i.id', '=', 'p.invoice_id')
                ->where('i.customer_id', $customerId)
                ->max('p.created_at');

            return $m ? strtotime((string) $m) : null;
        } catch (\Throwable) {
            return null;
        }
    }

    private function lastContactTimestamp(int $customerId): ?int
    {
        if (! Schema::hasTable('customer_contact_log')) {
            return null;
        }

        try {
            $m = DB::table('customer_contact_log')->where('customer_id', $customerId)->max('created_at');

            return $m ? strtotime((string) $m) : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @return array<int, object>
     */
    private function invoicesByJob(int $customerId): array
    {
        if (! Schema::hasTable('invoices')) {
            return [];
        }

        $cols = ['id', 'invoice_number', 'payment_status', 'balance', 'created_at'];
        if (Schema::hasColumn('invoices', 'job_id')) {
            $cols[] = 'job_id';
        }
        if (Schema::hasColumn('invoices', 'final_total')) {
            $cols[] = 'final_total';
        }

        try {
            $rows = DB::table('invoices')->where('customer_id', $customerId)->orderByDesc('id')->get($cols);
        } catch (\Throwable) {
            return [];
        }

        $out = [];
        foreach ($rows as $ir) {
            $jid = (int) ($ir->job_id ?? 0);
            if ($jid && ! isset($out[$jid])) {
                $invNum = trim((string) ($ir->invoice_number ?? ''));
                $href = route('invoices.index', array_filter([
                    'customer_id' => $customerId,
                    'q' => $invNum !== '' ? $invNum : null,
                ], fn ($v) => $v !== null && $v !== ''));
                $o = (array) $ir;
                $o['invoice_list_href'] = $href;
                $out[$jid] = (object) $o;
            }
        }

        return $out;
    }

    /**
     * Line items only for given job IDs (same jobs as the CRM timeline) — avoids scanning every historical line for the customer.
     *
     * @param  list<int>  $jobIds
     * @return array<int, list<object>>
     */
    private function invoiceItemsByJobForJobs(int $customerId, array $jobIds): array
    {
        if ($jobIds === []) {
            return [];
        }

        if (! Schema::hasTable('invoice_items') || ! Schema::hasTable('invoices')) {
            return [];
        }

        if (! Schema::hasColumn('invoices', 'job_id')) {
            return [];
        }

        try {
            $rows = DB::table('invoice_items as ii')
                ->join('invoices as i', 'i.id', '=', 'ii.invoice_id')
                ->where('i.customer_id', $customerId)
                ->whereIn('i.job_id', $jobIds)
                ->select('i.job_id', 'ii.item_name', 'ii.qty', 'ii.total')
                ->get();
        } catch (\Throwable) {
            return [];
        }

        $out = [];
        foreach ($rows as $it) {
            $jid = (int) $it->job_id;
            $out[$jid] ??= [];
            $out[$jid][] = $it;
        }

        return $out;
    }

    /**
     * @return list<object>
     */
    private function loadAttachments(int $customerId): array
    {
        if (! Schema::hasTable('customer_attachments')) {
            return [];
        }

        try {
            $q = DB::table('customer_attachments as a')->where('a.customer_id', $customerId);

            if (Schema::hasTable('employees')) {
                $q->leftJoin('employees as e', 'e.id', '=', 'a.uploaded_by')
                    ->select('a.*', 'e.name as uploader');
            } else {
                $q->select('a.*');
            }

            if (Schema::hasColumn('customer_attachments', 'created_at')) {
                $q->orderByDesc('a.created_at');
            }
            $q->orderByDesc('a.id');

            return $q->get()->all();
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * @return list<object>
     */
    private function loadContactLog(int $customerId): array
    {
        if (! Schema::hasTable('customer_contact_log') || ! Schema::hasTable('employees')) {
            return [];
        }

        try {
            $q = DB::table('customer_contact_log as l')
                ->join('employees as e', 'e.id', '=', 'l.employee_id')
                ->where('l.customer_id', $customerId)
                ->select('l.*', 'e.name as emp_name');

            if (Schema::hasColumn('customer_contact_log', 'created_at')) {
                $q->orderByDesc('l.created_at');
            }
            $q->orderByDesc('l.id')->limit(25);

            $rows = $q->get()->all();
            foreach ($rows as $lg) {
                $ch = strtolower(trim((string) ($lg->channel ?? '')));
                $lg->channel_css_class = $this->contactChannelClass($ch);
                $lg->channel_display_label = $this->contactChannelLabel($ch);
            }

            return $rows;
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * @return array{revenue: float, cost: float, profit: float, from_jobs: bool}|null
     */
    private function adminProfit(int $customerId, float $totalJobAmount, float $invTotal): ?array
    {
        if (! Schema::hasTable('invoices')) {
            return null;
        }

        try {
            $q = DB::table('invoices')->where('customer_id', $customerId);
            $rev = 0.0;
            $cost = 0.0;

            if (Schema::hasColumn('invoices', 'final_total')) {
                $rev = (float) (clone $q)->sum('final_total');
            }
            if (Schema::hasColumn('invoices', 'vendor_total')) {
                $cost = (float) (clone $q)->sum('vendor_total');
            }

            $fromJobs = false;
            if ($rev == 0.0 && $totalJobAmount > 0) {
                $rev = $totalJobAmount;
                $cost = Schema::hasColumn('jobs', 'purchase_cost')
                    ? (float) DB::table('jobs')->where('customer_id', $customerId)->sum('purchase_cost')
                    : 0.0;
                $fromJobs = true;
            }

            return [
                'revenue' => $rev,
                'cost' => $cost,
                'profit' => $rev - $cost,
                'from_jobs' => $fromJobs,
            ];
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function crmUrls(string $role, int $customerId, string $customerName): array
    {
        $enc = rawurlencode($customerName);

        $newJobWithCustomer = route('employee.jobs.create').'?'.http_build_query([
            'customer_id' => $customerId,
            'customer_name' => $customerName,
        ]);

        $invoiceListForCustomer = route('invoices.index', ['customer_id' => $customerId]);

        return [
            'customersBack' => match ($role) {
                'admin' => route('admin.customers.index'),
                'accountant' => route('accountant.customers.index'),
                default => route('employee.customers.index'),
            },
            'newJob' => match ($role) {
                'admin' => route('admin.jobs.index'),
                default => $newJobWithCustomer,
            },
            'invoices' => $invoiceListForCustomer,
            'editCustomer' => $role === 'employee'
                ? route('employee.customers.edit', $customerId)
                : route('admin.customers.show', $customerId),
            'jobViewBase' => $role === 'admin' ? route('admin.jobs.index') : route('employee.jobs.index'),
            'cloneJobQuery' => '?customer_id='.$customerId.'&customer_name='.$enc,
            'customerNameEncoded' => $enc,
        ];
    }

    /**
     * @return array<string, array{color: string, bg: string, dot: bool}>
     */
    private function jobStatusMap(): array
    {
        return [
            'Pending' => ['color' => '#F59E0B', 'bg' => 'rgba(245,158,11,.15)', 'dot' => true, 'twBadge' => 'border-amber-500/40 bg-amber-500/15 text-amber-300', 'twDot' => 'bg-amber-400'],
            'In Progress' => ['color' => '#EAB308', 'bg' => 'rgba(234,179,8,.18)', 'dot' => true, 'twBadge' => 'border-yellow-400/40 bg-yellow-400/10 text-yellow-200', 'twDot' => 'bg-yellow-300'],
            'On Hold' => ['color' => '#F87171', 'bg' => 'rgba(248,113,113,.15)', 'dot' => false, 'twBadge' => 'border-red-500/40 bg-red-500/15 text-red-300', 'twDot' => 'bg-red-400'],
            'Completed' => ['color' => '#10B981', 'bg' => 'rgba(16,185,129,.18)', 'dot' => false, 'twBadge' => 'border-emerald-500/40 bg-emerald-500/15 text-emerald-300', 'twDot' => 'bg-emerald-400'],
            'Delivered' => ['color' => '#14B8A6', 'bg' => 'rgba(20,184,166,.18)', 'dot' => false, 'twBadge' => 'border-teal-500/40 bg-teal-500/15 text-teal-300', 'twDot' => 'bg-teal-400'],
            'Cancelled' => ['color' => '#EF4444', 'bg' => 'rgba(239,68,68,.18)', 'dot' => false, 'twBadge' => 'border-red-500/40 bg-red-500/15 text-red-300', 'twDot' => 'bg-red-400'],
        ];
    }

    // --- Employee customer directory (create / edit) ---

    /** @var array<string, string> */
    private const EMPLOYEE_DIVISION_ACCENT = [
        'GC' => '#FFEE32',
        'CP' => '#7C3AED',
        'DC' => '#059669',
        'AU' => '#D97706',
    ];

    public function employeeDirectoryCreateView(): InertiaResponse
    {
        $customerSearchUrl = route('customers.search');
        $crmUrlTpl = CustomerSearchUrlTemplates::crmCustomerShowTemplate();
        $editUrlTpl = CustomerSearchUrlTemplates::employeeCustomerEditTemplate();

        if (! Schema::hasTable('customers')) {
            return Inertia::render('Employee/Customers/Create', InertiaProps::encode([
                'hasCustomersTable' => false,
                'divisions' => [],
                'customerSearchUrl' => $customerSearchUrl,
                'crmUrlTpl' => $crmUrlTpl,
                'editUrlTpl' => $editUrlTpl,
                'employeeDashboardUrl' => route('employee.dashboard'),
                'employeeCustomersIndexUrl' => route('employee.customers.index'),
                'employeeCustomersCreateUrl' => route('employee.customers.create'),
                'storeUrl' => route('employee.customers.store'),
                'formOld' => Session::getOldInput(),
            ]));
        }

        $divisions = $this->employeeActiveDivisions();

        return Inertia::render('Employee/Customers/Create', InertiaProps::encode([
            'hasCustomersTable' => true,
            'divisions' => $divisions,
            'customerSearchUrl' => $customerSearchUrl,
            'crmUrlTpl' => $crmUrlTpl,
            'editUrlTpl' => $editUrlTpl,
            'employeeDashboardUrl' => route('employee.dashboard'),
            'employeeCustomersIndexUrl' => route('employee.customers.index'),
            'employeeCustomersCreateUrl' => route('employee.customers.create'),
            'storeUrl' => route('employee.customers.store'),
            'formOld' => Session::getOldInput(),
        ]));
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    public function employeeDirectoryStore(Request $request, array $validated): RedirectResponse
    {
        if (! Schema::hasTable('customers')) {
            return back()->with('error', 'Customers table is not available.');
        }

        $validated = $this->mapEmployeeCustomerValidatedArray($validated);

        if (DB::table('customers')->where('mobile', $validated['mobile'])->exists()) {
            return back()->with('error', 'A customer with this mobile number already exists.')->withInput();
        }

        $empId = (int) $request->user()->id;
        $row = $this->employeeCustomerRowForInsert($validated, $empId);

        try {
            $newId = DB::transaction(function () use ($row, $request, $validated, $empId) {
                $id = DB::table('customers')->insertGetId($row);
                $this->employeeLogActivity(
                    $request,
                    $empId,
                    $id,
                    'create_customer',
                    'customers',
                    'Created customer: '.$validated['name']
                );

                return $id;
            });
        } catch (\Throwable) {
            return back()->with('error', 'Failed to save customer. Please try again.')->withInput();
        }

        return redirect()
            ->route('employee.customers.create')
            ->with('success', 'Customer saved successfully.')
            ->with('new_customer_id', $newId);
    }

    public function employeeDirectoryEditView(int $customer): InertiaResponse|RedirectResponse
    {
        if (! Schema::hasTable('customers')) {
            return redirect()
                ->route('employee.customers.create')
                ->with('error', 'Customers table is not available.');
        }

        $row = $this->findEditableEmployeeCustomer($customer);

        if ($row === null) {
            return redirect()
                ->route('employee.customers.create')
                ->with('error', 'Customer not found.');
        }

        $divisions = $this->employeeActiveDivisions();
        $avatarColor = $this->employeeDivisionAccentHex($row, $divisions);

        return Inertia::render('Employee/Customers/Edit', InertiaProps::encode([
            'customer' => $row,
            'divisions' => $divisions,
            'avatarColor' => $avatarColor,
            'employeeDashboardUrl' => route('employee.dashboard'),
            'employeeCustomersCreateUrl' => route('employee.customers.create'),
            'crmUrl' => route('crm.customers.show', $customer),
            'updateUrl' => route('employee.customers.update', $customer),
            'formOld' => Session::getOldInput(),
        ]));
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    public function employeeDirectoryUpdate(Request $request, int $customer, array $validated): RedirectResponse
    {
        if (! Schema::hasTable('customers')) {
            return redirect()
                ->route('employee.customers.create')
                ->with('error', 'Customers table is not available.');
        }

        $existing = $this->findEditableEmployeeCustomer($customer);

        if ($existing === null) {
            return redirect()
                ->route('employee.customers.create')
                ->with('error', 'Customer not found.');
        }

        if (! isset($validated['division_id']) || (int) $validated['division_id'] === 0) {
            $validated['division_id'] = (int) ($existing->division_id ?? 0);
        }

        $validated = $this->mapEmployeeCustomerValidatedArray($validated);

        if (DB::table('customers')->where('mobile', $validated['mobile'])->where('id', '!=', $customer)->exists()) {
            return back()->with('error', 'Another customer already has this mobile number.')->withInput();
        }

        $empId = (int) $request->user()->id;
        $updateRow = $this->employeeCustomerRowForUpdate($validated);

        if ($updateRow === []) {
            return back()->with('error', 'Could not save. Please try again.')->withInput();
        }

        try {
            DB::transaction(function () use ($updateRow, $request, $empId, $customer, $validated) {
                DB::table('customers')->where('id', $customer)->update($updateRow);
                $this->employeeLogActivity(
                    $request,
                    $empId,
                    $customer,
                    'edit_customer',
                    'customers',
                    "Updated customer: {$validated['name']} (ID:{$customer})"
                );
            });
        } catch (\Throwable) {
            return back()->with('error', 'Could not save. Please try again.')->withInput();
        }

        return redirect()
            ->route('employee.customers.edit', $customer)
            ->with('success', 'Customer "'.$validated['name'].'" updated successfully.');
    }

    private function findEditableEmployeeCustomer(int $id): ?object
    {
        $q = DB::table('customers')->where('id', $id);

        if (Schema::hasColumn('customers', 'status')) {
            $q->where('status', '!=', 'deleted');
        }

        $row = $q->first();

        return $row ?: null;
    }

    /**
     * @param  Collection<int, object{id: int, short_code: string}>  $divisions
     */
    private function employeeDivisionAccentHex(object $customer, Collection $divisions): string
    {
        $divId = (int) ($customer->division_id ?? 0);
        $code = 'GC';

        foreach ($divisions as $d) {
            if ((int) $d->id === $divId) {
                $code = strtoupper(trim((string) $d->short_code));

                break;
            }
        }

        return self::EMPLOYEE_DIVISION_ACCENT[$code] ?? '#FFEE32';
    }

    /**
     * @return Collection<int, object{id: int, name: string, short_code: string}>
     */
    private function employeeActiveDivisions()
    {
        if (! Schema::hasTable('divisions')) {
            return collect();
        }

        $q = DB::table('divisions')->orderBy('name');

        if (Schema::hasColumn('divisions', 'status')) {
            $q->where('status', 'active');
        }

        return $q->get(['id', 'name', 'short_code']);
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    private function mapEmployeeCustomerValidatedArray(array $validated): array
    {
        return [
            'name' => trim((string) $validated['name']),
            'mobile' => (string) $validated['mobile'],
            'mobile2' => trim((string) ($validated['mobile2'] ?? '')),
            'email' => trim((string) ($validated['email'] ?? '')),
            'address' => trim((string) ($validated['address'] ?? '')),
            'area' => trim((string) ($validated['area'] ?? '')),
            'division_id' => (int) ($validated['division_id'] ?? 0),
            'site_type' => $this->employeeWhitelistSiteType($validated['site_type'] ?? null),
            'notes' => trim((string) ($validated['notes'] ?? '')),
        ];
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    private function employeeCustomerRowForInsert(array $validated, int $empId): array
    {
        $divisionId = max(0, (int) ($validated['division_id'] ?? 0));

        $mobile2 = $validated['mobile2'] === '' ? null : $validated['mobile2'];
        $email = $validated['email'] === '' ? null : $validated['email'];

        $candidates = [
            'name' => $validated['name'],
            'mobile' => $validated['mobile'],
            'mobile2' => $mobile2,
            'email' => $email,
            'address' => $validated['address'] === '' ? null : $validated['address'],
            'area' => $validated['area'] === '' ? null : $validated['area'],
            'division_id' => $divisionId,
            'site_type' => $validated['site_type'],
            'notes' => $validated['notes'] === '' ? null : $validated['notes'],
            'created_by' => $empId,
        ];

        $row = [];
        foreach ($candidates as $column => $value) {
            if (Schema::hasColumn('customers', $column)) {
                $row[$column] = $value;
            }
        }

        if (! array_key_exists('name', $row) || ! array_key_exists('mobile', $row)) {
            throw new \InvalidArgumentException('customers row missing required columns');
        }

        if (Schema::hasColumn('customers', 'created_at')) {
            $row['created_at'] = now();
        }

        return $row;
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    private function employeeCustomerRowForUpdate(array $validated): array
    {
        $divisionId = max(0, (int) ($validated['division_id'] ?? 0));

        $mobile2 = $validated['mobile2'] === '' ? null : $validated['mobile2'];
        $email = $validated['email'] === '' ? null : $validated['email'];

        $candidates = [
            'name' => $validated['name'],
            'mobile' => $validated['mobile'],
            'mobile2' => $mobile2,
            'email' => $email,
            'address' => $validated['address'] === '' ? null : $validated['address'],
            'area' => $validated['area'] === '' ? null : $validated['area'],
            'division_id' => $divisionId,
            'site_type' => $validated['site_type'],
            'notes' => $validated['notes'] === '' ? null : $validated['notes'],
        ];

        $row = [];
        foreach ($candidates as $column => $value) {
            if (Schema::hasColumn('customers', $column)) {
                $row[$column] = $value;
            }
        }

        if (Schema::hasColumn('customers', 'updated_at')) {
            $row['updated_at'] = now();
        }

        return $row;
    }

    private function employeeLogActivity(
        Request $request,
        int $employeeId,
        int $recordId,
        string $action,
        string $module,
        string $details,
    ): void {
        if (! Schema::hasTable('activity_log')) {
            return;
        }

        $row = [
            'employee_id' => $employeeId,
            'action' => $action,
            'module' => $module,
            'record_id' => $recordId,
            'details' => $details,
            'ip_address' => $request->ip(),
        ];

        if (Schema::hasColumn('activity_log', 'created_at')) {
            $row['created_at'] = now();
        }

        try {
            DB::table('activity_log')->insert($row);
        } catch (\Throwable) {
            //
        }
    }

    private function employeeWhitelistSiteType(mixed $raw): string
    {
        $s = is_string($raw) ? trim($raw) : '';

        return in_array($s, CustomerValidation::siteTypes(), true) ? $s : 'home';
    }

    /**
     * @param  mixed  $raw
     */
}
