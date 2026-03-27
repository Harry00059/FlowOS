<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * GC walk-in Quick Bill (legacy quick_bill.php parity): GC-QB-###, optional GST 18%,
 * approval threshold, optional admin push when pending approval.
 */
final class QuickBillService
{
    public function __construct(
        private readonly FlowchatPushSender $flowchatPush,
    ) {}

    /**
     * @return array{invoice_id: int, invoice_number: string, needs_approval: bool}
     */
    public function save(Request $request, int $empId): array
    {
        if (! Schema::hasTable('invoices')) {
            throw new \RuntimeException('Invoices table missing.');
        }

        $custName = trim((string) $request->input('cust_name', ''));
        $custMobileRaw = trim((string) $request->input('cust_mobile', ''));
        $custMobile = preg_replace('/\D/', '', $custMobileRaw) ?? '';
        if (strlen($custMobile) > 10) {
            $custMobile = substr($custMobile, -10);
        }

        $paymentMode = $this->whitelist((string) $request->input('payment_mode', 'cash'), ['cash', 'gpay', 'neft', 'n_a'], 'cash');
        $gstEnabled = $request->boolean('gst_enabled');
        $notes = trim((string) $request->input('notes', ''));

        $itemNames = $request->input('item_name', []);
        $itemQtys = $request->input('item_qty', []);
        $itemPrices = $request->input('item_price', []);
        $itemVendors = $request->input('item_vendor', []);
        $itemCosts = $request->input('item_cost', []);

        $validItems = $this->normalizeItems($itemNames, $itemQtys, $itemPrices, $itemVendors, $itemCosts);

        if ($custName === '') {
            throw new \InvalidArgumentException('Customer name is required.');
        }
        if ($validItems === []) {
            throw new \InvalidArgumentException('Add at least one item.');
        }

        $hasPricedLine = false;
        foreach ($validItems as $it) {
            if ($it['price'] > 0) {
                $hasPricedLine = true;
                break;
            }
        }
        if (! $hasPricedLine) {
            throw new \InvalidArgumentException('Add at least one item with a selling price.');
        }

        $gcDivisionId = $this->resolveGcDivisionId();

        return DB::transaction(function () use (
            $request,
            $empId,
            $custName,
            $custMobile,
            $paymentMode,
            $gstEnabled,
            $notes,
            $validItems,
            $gcDivisionId,
        ) {
            $customerId = $this->findOrCreateCustomer($custName, $custMobile, $gcDivisionId, $empId);

            $subtotal = 0.0;
            $vendorTotal = 0.0;
            foreach ($validItems as $it) {
                $subtotal += $it['total'];
                $vendorTotal += $it['qty'] * $it['cost'];
            }

            $gstAmount = $gstEnabled ? round($subtotal * 0.18, 2) : 0.0;
            $finalTotal = round($subtotal + $gstAmount, 2);

            $profitExclGst = $subtotal - $vendorTotal;
            $profitPct = $vendorTotal > 0 ? round(($profitExclGst / $vendorTotal) * 100, 2) : 0.0;

            $threshold = $this->approvalThreshold();
            $needsApproval = $finalTotal > $threshold;

            if ($needsApproval) {
                $balance = $finalTotal;
                $amountPaid = 0.0;
                $payStatus = 'pending_approval';
            } else {
                $balance = 0.0;
                $amountPaid = $finalTotal;
                $payStatus = 'paid';
            }

            $gstType = $gstEnabled ? '18_added' : 'none';

            $invoiceNumber = $this->allocateNextGcQuickBillNumber();

            $insert = $this->buildInvoiceInsertPayload(
                $invoiceNumber,
                $gcDivisionId,
                $customerId,
                null,
                $vendorTotal,
                $profitPct,
                $subtotal,
                $gstAmount,
                $finalTotal,
                $amountPaid,
                $balance,
                $payStatus,
                $paymentMode,
                $gstType,
                $notes,
                $empId,
            );

            $newInvId = (int) DB::table('invoices')->insertGetId($insert);

            if (! array_key_exists('gst_type', $insert) && Schema::hasColumn('invoices', 'gst_type')) {
                DB::table('invoices')->where('id', $newInvId)->update(['gst_type' => $gstType]);
            }

            $this->insertInvoiceItems($newInvId, $validItems);

            if (! $needsApproval) {
                $this->insertPaymentRow($newInvId, $customerId, $finalTotal, $finalTotal, $paymentMode, $empId);
            } else {
                $this->notifyAdminsLargeInvoice($invoiceNumber, $finalTotal, $custName);
            }

            $this->logActivity($request, $empId, 'quick_bill', $newInvId, 'Quick Bill: '.$invoiceNumber.' | '.$custName.' | ₹'.$finalTotal);

            return [
                'invoice_id' => $newInvId,
                'invoice_number' => $invoiceNumber,
                'needs_approval' => $needsApproval,
            ];
        });
    }

    private function resolveGcDivisionId(): int
    {
        if (! Schema::hasTable('divisions')) {
            return 1;
        }

        $id = DB::table('divisions')->where('short_code', 'GC')->value('id');

        return $id !== null ? (int) $id : 1;
    }

    private function approvalThreshold(): float
    {
        if (! Schema::hasTable('company_settings')) {
            return 10000.0;
        }

        $v = DB::table('company_settings')
            ->where('setting_key', 'invoice_approval_threshold')
            ->value('setting_value');

        if ($v !== null && is_numeric($v)) {
            return (float) $v;
        }

        return 10000.0;
    }

    /**
     * Next GC-QB-NNN based on existing invoice_number rows (legacy LIKE GC-QB-%).
     */
    private function allocateNextGcQuickBillNumber(): string
    {
        $last = DB::table('invoices')
            ->where('invoice_number', 'like', 'GC-QB-%')
            ->orderByDesc('id')
            ->lockForUpdate()
            ->value('invoice_number');

        $next = 1;
        if ($last !== null && preg_match('/GC-QB-(\d+)/', (string) $last, $m)) {
            $next = (int) $m[1] + 1;
        }

        return 'GC-QB-'.str_pad((string) $next, 3, '0', STR_PAD_LEFT);
    }

    private function findOrCreateCustomer(string $name, string $mobileDigits, int $gcDivisionId, int $empId): int
    {
        if (! Schema::hasTable('customers')) {
            throw new \RuntimeException('Customers table missing.');
        }

        if ($mobileDigits !== '') {
            $existing = DB::table('customers')->where('mobile', $mobileDigits)->value('id');
            if ($existing !== null) {
                return (int) $existing;
            }
        }

        $row = [
            'name' => $name,
            'mobile' => $mobileDigits,
            'division_id' => $gcDivisionId,
            'status' => 'active',
            'created_by' => $empId,
        ];
        $filtered = [];
        foreach ($row as $k => $v) {
            if (Schema::hasColumn('customers', $k)) {
                $filtered[$k] = $v;
            }
        }

        return (int) DB::table('customers')->insertGetId($filtered);
    }

    /**
     * @param  list<string|null>  $names
     * @param  list<mixed>  $qtys
     * @param  list<mixed>  $prices
     * @param  list<mixed>  $vendors
     * @param  list<mixed>  $costs
     * @return list<array{name: string, qty: int, price: float, cost: float, vendor_name: string, total: float}>
     */
    private function normalizeItems(array $names, array $qtys, array $prices, array $vendors, array $costs): array
    {
        $out = [];
        $max = max(count($names), count($qtys), count($prices));
        for ($i = 0; $i < $max; $i++) {
            $name = trim((string) ($names[$i] ?? ''));
            if ($name === '') {
                continue;
            }
            $qty = max(1, (int) ($qtys[$i] ?? 1));
            $price = max(0.0, (float) ($prices[$i] ?? 0));
            $cost = max(0.0, (float) ($costs[$i] ?? 0));
            $vendorName = trim((string) ($vendors[$i] ?? ''));
            $total = round($qty * $price, 2);
            $out[] = [
                'name' => $name,
                'qty' => $qty,
                'price' => $price,
                'cost' => $cost,
                'vendor_name' => $vendorName,
                'total' => $total,
            ];
        }

        return $out;
    }

    /**
     * @param  list<array{name: string, qty: int, price: float, cost: float, vendor_name: string, total: float}>  $items
     */
    private function insertInvoiceItems(int $invoiceId, array $items): void
    {
        if (! Schema::hasTable('invoice_items')) {
            return;
        }

        foreach ($items as $item) {
            $row = [
                'invoice_id' => $invoiceId,
                'item_name' => $item['name'],
                'qty' => $item['qty'],
                'vendor_price' => $item['cost'],
                'selling_price' => $item['price'],
                'total' => $item['total'],
                'item_source' => 'stock',
                'show_to_customer' => 1,
            ];
            if (Schema::hasColumn('invoice_items', 'vendor_name')) {
                $row['vendor_name'] = $item['vendor_name'];
            }
            $filtered = [];
            foreach ($row as $k => $v) {
                if (Schema::hasColumn('invoice_items', $k)) {
                    $filtered[$k] = $v;
                }
            }
            if ($filtered !== []) {
                DB::table('invoice_items')->insert($filtered);
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function buildInvoiceInsertPayload(
        string $invoiceNumber,
        int $divisionId,
        int $customerId,
        ?int $jobId,
        float $vendorTotal,
        float $profitPct,
        float $subtotal,
        float $gstAmount,
        float $finalTotal,
        float $amountPaid,
        float $balance,
        string $payStatus,
        string $paymentMode,
        string $gstType,
        string $notes,
        int $empId,
    ): array {
        $insert = [];
        if (Schema::hasColumn('invoices', 'invoice_number')) {
            $insert['invoice_number'] = $invoiceNumber;
        }
        if (Schema::hasColumn('invoices', 'division_id')) {
            $insert['division_id'] = $divisionId;
        }
        if (Schema::hasColumn('invoices', 'customer_id')) {
            $insert['customer_id'] = $customerId;
        }
        if (Schema::hasColumn('invoices', 'job_id')) {
            $insert['job_id'] = $jobId;
        }
        if (Schema::hasColumn('invoices', 'vendor_total')) {
            $insert['vendor_total'] = $vendorTotal;
        }
        if (Schema::hasColumn('invoices', 'profit_pct')) {
            $insert['profit_pct'] = $profitPct;
        }
        if (Schema::hasColumn('invoices', 'subtotal')) {
            $insert['subtotal'] = $subtotal;
        }
        if (Schema::hasColumn('invoices', 'gst_amount')) {
            $insert['gst_amount'] = $gstAmount;
        }
        if (Schema::hasColumn('invoices', 'final_total')) {
            $insert['final_total'] = $finalTotal;
        }
        if (Schema::hasColumn('invoices', 'amount_paid')) {
            $insert['amount_paid'] = $amountPaid;
        }
        if (Schema::hasColumn('invoices', 'balance')) {
            $insert['balance'] = $balance;
        }
        if (Schema::hasColumn('invoices', 'payment_status')) {
            $insert['payment_status'] = $payStatus;
        }
        if (Schema::hasColumn('invoices', 'payment_mode')) {
            $insert['payment_mode'] = $paymentMode;
        }
        if (Schema::hasColumn('invoices', 'notes')) {
            $insert['notes'] = $notes;
        }
        if (Schema::hasColumn('invoices', 'created_by')) {
            $insert['created_by'] = $empId;
        }
        if (Schema::hasColumn('invoices', 'gst_type')) {
            $insert['gst_type'] = $gstType;
        }
        if (Schema::hasColumn('invoices', 'created_at')) {
            $insert['created_at'] = now();
        }
        if (Schema::hasColumn('invoices', 'updated_at')) {
            $insert['updated_at'] = now();
        }

        return $insert;
    }

    private function insertPaymentRow(int $invoiceId, int $customerId, float $amountPaid, float $finalTotal, string $paymentMode, int $empId): void
    {
        if (! Schema::hasTable('payments')) {
            return;
        }

        $ptype = $amountPaid >= $finalTotal ? 'full' : 'partial';
        $pay = [
            'invoice_id' => $invoiceId,
            'customer_id' => $customerId,
            'amount' => $amountPaid,
            'payment_type' => $ptype,
            'payment_mode' => $paymentMode,
            'received_by' => $empId,
        ];
        $payRow = [];
        foreach ($pay as $k => $v) {
            if (Schema::hasColumn('payments', $k)) {
                $payRow[$k] = $v;
            }
        }
        if ($payRow !== []) {
            if (Schema::hasColumn('payments', 'created_at')) {
                $payRow['created_at'] = now();
            }
            DB::table('payments')->insert($payRow);
        }
    }

    private function notifyAdminsLargeInvoice(string $invoiceNumber, float $finalTotal, string $custName): void
    {
        if (! $this->flowchatPush->isConfigured()) {
            return;
        }

        if (! Schema::hasTable('employees') || ! Schema::hasColumn('employees', 'role')) {
            return;
        }

        $q = DB::table('employees')->select('id')->whereRaw('LOWER(TRIM(role)) = ?', ['admin']);
        if (Schema::hasColumn('employees', 'status')) {
            $q->where('status', 'active');
        }

        $ids = $q->pluck('id')->all();
        $url = route('invoices.index', ['q' => $invoiceNumber], absolute: true);
        $body = '₹'.number_format($finalTotal, 2).' · '.$custName.' — needs approval';

        foreach ($ids as $adminId) {
            $this->flowchatPush->send((int) $adminId, [
                'title' => '💳 Large invoice · '.$invoiceNumber,
                'body' => $body,
                'url' => $url,
            ]);
        }
    }

    private function logActivity(Request $request, int $employeeId, string $action, int $recordId, string $details): void
    {
        if (! Schema::hasTable('activity_log')) {
            return;
        }

        $payload = [
            'employee_id' => $employeeId,
            'action' => $action,
            'module' => 'invoices',
            'record_id' => $recordId,
            'details' => $details,
            'ip_address' => $request->ip(),
        ];
        if (Schema::hasColumn('activity_log', 'created_at')) {
            $payload['created_at'] = now();
        }

        try {
            DB::table('activity_log')->insert($payload);
        } catch (\Throwable) {
            //
        }
    }

    /**
     * @param  list<string>  $allowed
     */
    private function whitelist(string $value, array $allowed, string $default): string
    {
        return in_array($value, $allowed, true) ? $value : $default;
    }
}
