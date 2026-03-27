<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Shared invoice row, line items, payments, and company settings for PDF + HTML preview.
 */
final class InvoiceDocumentLoader
{
    /**
     * @var array<string, string>
     */
    private const COMPANY_DEFAULTS = [
        'company_name' => 'SST Ventures',
        'address' => 'Sholinganallur, Chennai - 600119',
        'phone' => '+91 99999 99999',
        'email' => 'contact@sstventures.in',
        'gstin' => '33XXXXX1234X1ZX',
        'invoice_footer' => 'Thank you for your business.',
    ];

    public static function resolveInvoiceId(string $param): ?int
    {
        $param = trim($param);
        if ($param === '' || ! Schema::hasTable('invoices')) {
            return null;
        }

        if (ctype_digit($param)) {
            $id = (int) $param;

            return $id > 0 ? $id : null;
        }

        if (! Schema::hasColumn('invoices', 'invoice_number')) {
            return null;
        }

        $id = DB::table('invoices')
            ->where('invoice_number', $param)
            ->value('id');

        return $id !== null ? (int) $id : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function loadInvoiceRow(int $invoiceId): ?array
    {
        $q = DB::table('invoices as i')
            ->where('i.id', $invoiceId);

        if (Schema::hasTable('customers') && Schema::hasColumn('invoices', 'customer_id')) {
            $q->leftJoin('customers as c', 'c.id', '=', 'i.customer_id');
        }

        if (Schema::hasTable('divisions') && Schema::hasColumn('invoices', 'division_id')) {
            $q->leftJoin('divisions as d', 'd.id', '=', 'i.division_id');
        }

        if (Schema::hasTable('jobs') && Schema::hasColumn('invoices', 'job_id')) {
            $q->leftJoin('jobs as j', 'j.id', '=', 'i.job_id');
        }

        if (Schema::hasTable('employees') && Schema::hasColumn('invoices', 'created_by')) {
            $q->leftJoin('employees as e', 'e.id', '=', 'i.created_by');
        } elseif (Schema::hasTable('users') && Schema::hasColumn('invoices', 'created_by')) {
            $q->leftJoin('users as e', 'e.id', '=', 'i.created_by');
        }

        $select = ['i.*'];
        $hasCustomerJoin = Schema::hasTable('customers') && Schema::hasColumn('invoices', 'customer_id');
        if ($hasCustomerJoin) {
            $select[] = 'c.name as customer_name';
            $select[] = 'c.mobile';
            if (Schema::hasColumn('customers', 'mobile2')) {
                $select[] = 'c.mobile2';
            } else {
                $select[] = DB::raw('NULL as mobile2');
            }
            if (Schema::hasColumn('customers', 'address')) {
                $select[] = 'c.address';
            } else {
                $select[] = DB::raw('NULL as address');
            }
            if (Schema::hasColumn('customers', 'area')) {
                $select[] = 'c.area';
            } else {
                $select[] = DB::raw('NULL as area');
            }
            if (Schema::hasColumn('customers', 'email')) {
                $select[] = 'c.email as customer_email';
            } else {
                $select[] = DB::raw('NULL as customer_email');
            }
        } else {
            $select = array_merge($select, [
                DB::raw('NULL as customer_name'),
                DB::raw('NULL as mobile'),
                DB::raw('NULL as mobile2'),
                DB::raw('NULL as address'),
                DB::raw('NULL as area'),
                DB::raw('NULL as customer_email'),
            ]);
        }

        if (Schema::hasTable('divisions')) {
            $select[] = 'd.name as division_name';
            $select[] = 'd.short_code';
        } else {
            $select[] = DB::raw('NULL as division_name');
            $select[] = DB::raw('NULL as short_code');
        }

        if (Schema::hasTable('jobs')) {
            $select[] = 'j.job_number';
            if (Schema::hasColumn('jobs', 'service_type')) {
                $select[] = 'j.service_type';
            } else {
                $select[] = DB::raw('NULL as service_type');
            }
            if (Schema::hasColumn('jobs', 'assigned_to')) {
                $select[] = 'j.assigned_to as job_assigned_to';
            } else {
                $select[] = DB::raw('NULL as job_assigned_to');
            }
        } else {
            $select[] = DB::raw('NULL as job_number');
            $select[] = DB::raw('NULL as service_type');
            $select[] = DB::raw('NULL as job_assigned_to');
        }

        if (Schema::hasTable('employees') || Schema::hasTable('users')) {
            $select[] = 'e.name as created_by_name';
        } else {
            $select[] = DB::raw('NULL as created_by_name');
        }

        $q->select($select);

        $row = $q->first();

        return $row === null ? null : (array) $row;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function loadItems(int $invoiceId): array
    {
        if (! Schema::hasTable('invoice_items')) {
            return [];
        }

        $q = DB::table('invoice_items')->where('invoice_id', $invoiceId);
        if (Schema::hasColumn('invoice_items', 'show_to_customer')) {
            $q->where(function ($w) {
                $w->whereNull('show_to_customer')->orWhere('show_to_customer', 1);
            });
        }

        return $q->orderBy('id')
            ->get(['item_name', 'qty', 'selling_price', 'total'])
            ->map(fn ($r) => (array) $r)
            ->all();
    }

    /**
     * All line items (legacy quick_print.php — no show_to_customer filter).
     *
     * @return list<array<string, mixed>>
     */
    public static function loadItemsAll(int $invoiceId): array
    {
        if (! Schema::hasTable('invoice_items')) {
            return [];
        }

        return DB::table('invoice_items')
            ->where('invoice_id', $invoiceId)
            ->orderBy('id')
            ->get(['item_name', 'qty', 'selling_price', 'total'])
            ->map(fn ($r) => (array) $r)
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function loadPayments(int $invoiceId): array
    {
        if (! Schema::hasTable('payments')) {
            return [];
        }

        $cols = ['amount', 'payment_mode', 'payment_type'];
        if (Schema::hasColumn('payments', 'created_at')) {
            $cols[] = 'created_at';
        }

        $order = Schema::hasColumn('payments', 'created_at') ? 'created_at' : (Schema::hasColumn('payments', 'id') ? 'id' : $cols[0]);

        return DB::table('payments')
            ->where('invoice_id', $invoiceId)
            ->orderBy($order)
            ->get($cols)
            ->map(fn ($r) => (array) $r)
            ->all();
    }

    /**
     * @return array<string, string>
     */
    public static function loadCompanySettings(): array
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
