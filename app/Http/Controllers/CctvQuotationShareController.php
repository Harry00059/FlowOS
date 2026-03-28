<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Support\CctvQuotationPdfToken;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/**
 * Public, token-verified CCTV quotation HTML (print / save as PDF). No login.
 *
 * Parity with legacy share.php: GET params `t`, optional `print`; token verified via
 * {@see CctvQuotationPdfToken} (and legacy pdf_share_verify when loaded).
 * Canonical URL: {@see route('cctv-quotations.public')} — `/cctv-quotations/{id}/share?t=…`
 */
class CctvQuotationShareController extends Controller
{
    /** @var array<string, string> */
    private const COMPANY_DEFAULTS = [
        'company_name' => 'SST Greenchip Solutions',
        'address' => 'Sholinganallur, Chennai',
        'phone' => '+91 99999 99999',
    ];

    public function __invoke(Request $request, int $quotation): Response|InertiaResponse
    {
        $token = trim((string) $request->query('t', ''));

        if ($quotation <= 0 || $token === '') {
            return $this->plainError(400, 'Invalid link. Please request a new one from SST Greenchip Solutions.');
        }

        if (! CctvQuotationPdfToken::verify($token, $quotation)) {
            return $this->plainError(403, 'This link has expired or is invalid. Please request a new one from SST Greenchip Solutions.');
        }

        if (! Schema::hasTable('gc_cctv_quotations')) {
            return $this->plainError(404, 'Quotation not found.');
        }

        $q = DB::table('gc_cctv_quotations as q')
            ->leftJoin('customers as c', 'c.id', '=', 'q.customer_id')
            ->leftJoin('jobs as j', 'j.id', '=', 'q.job_id')
            ->where('q.id', $quotation)
            ->select([
                'q.*',
                'c.name as customer_name',
                'c.mobile',
                'c.area',
                'j.job_number',
                'j.service_type',
            ])
            ->first();

        if ($q === null) {
            return $this->plainError(404, 'Quotation not found.');
        }

        $items = [];
        if (Schema::hasTable('gc_cctv_quotation_items')) {
            $items = DB::table('gc_cctv_quotation_items')
                ->where('quotation_id', $quotation)
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get()
                ->map(fn ($r) => (array) $r)
                ->all();
        }

        $company = $this->loadCompanySettings();
        $status = strtolower((string) ($q->status ?? 'pending'));
        $statusCfg = [
            'pending' => ['color' => '#92400E', 'bg' => '#FEF3C7', 'label' => 'Pending'],
            'approved' => ['color' => '#065F46', 'bg' => '#D1FAE5', 'label' => 'Approved'],
            'cancelled' => ['color' => '#B91C1C', 'bg' => '#FEE2E2', 'label' => 'Cancelled'],
            'converted' => ['color' => '#7C3AED', 'bg' => '#EDE9FE', 'label' => 'Converted'],
        ];
        $sc = $statusCfg[$status] ?? $statusCfg['pending'];

        $isPrint = $request->boolean('print');

        return Inertia::render('Cctv/PublicShare', [
            'q' => json_decode(json_encode($q, JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR),
            'items' => $items,
            'sc' => $sc,
            'company' => $company,
            'isPrint' => $isPrint,
        ]);
    }

    private function plainError(int $code, string $message): Response
    {
        return response($message, $code, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    /**
     * @return array<string, string>
     */
    private function loadCompanySettings(): array
    {
        $cs = self::COMPANY_DEFAULTS;

        if (! Schema::hasTable('company_settings')) {
            return $cs;
        }

        $rows = DB::table('company_settings')->get(['setting_key', 'setting_value']);

        foreach ($rows as $r) {
            $k = (string) ($r->setting_key ?? '');
            if ($k !== '' && isset($r->setting_value)) {
                $cs[$k] = html_entity_decode((string) $r->setting_value, ENT_QUOTES, 'UTF-8');
            }
        }

        return array_merge(self::COMPANY_DEFAULTS, $cs);
    }
}
