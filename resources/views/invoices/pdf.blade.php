@php
    use App\Support\InvoicePresentation;
    $money = static fn ($a): string => InvoicePresentation::money($a);
    $divColorDisplay = InvoicePresentation::divisionTextColor($inv['short_code'] ?? null);
    $totalAmountColor = '#047857';
    $paymentStatus = $inv['payment_status'] ?? 'pending';
    $pmLabels = InvoicePresentation::PAYMENT_MODE_LABELS;
    $psLabel = InvoicePresentation::PAYMENT_STATUS_LABELS[$paymentStatus]
        ?? InvoicePresentation::PAYMENT_STATUS_LABELS['pending'];
    $paymentModeLbl = $pmLabels[$inv['payment_mode'] ?? ''] ?? 'Unknown';
    $createdByName = $inv['created_by_name'] ?? '—';
    $jobNumber = $inv['job_number'] ?? null;
    $chrome = InvoicePresentation::paymentStatusChrome($inv);
    $statusBg = $chrome['bg'];
    $statusColor = $chrome['color'];
    $statusBorder = $chrome['border'];
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Invoice</title>
<style>
@page { margin: 16px 16px 18px; }
*{margin:0;padding:0;box-sizing:border-box}
body{font-family:DejaVu Sans,sans-serif;font-size:13px;color:#1f2937;line-height:1.5;background:#fff}
.inv-pro{max-width:100%;background:#fff;border:1px solid #e5e7eb}
.inv-pro-header-t{width:100%;border-collapse:collapse;border-bottom:1px solid #e5e7eb;page-break-inside:avoid}
.inv-pro-header-t td{vertical-align:top;padding:20px 28px 16px}
.inv-pro-header-t td.meta{text-align:right}
.inv-pro-company{font-size:21px;font-weight:bold;color:#111827;margin-bottom:4px}
.inv-pro-division{font-size:10px;font-weight:bold;text-transform:uppercase;letter-spacing:0.08em;margin-bottom:10px}
.inv-pro-contact{font-size:12px;color:#6b7280;line-height:1.6}
.inv-pro-contact strong{color:#374151}
.inv-pro-doctype{font-size:10px;font-weight:bold;text-transform:uppercase;letter-spacing:0.1em;color:#9ca3af;margin-bottom:4px}
.inv-pro-number{font-size:22px;font-weight:bold;color:#111827;margin-bottom:6px}
.inv-pro-date,.inv-pro-job{font-size:12px;color:#6b7280;margin-bottom:2px}
.inv-pro-status{display:inline-block;margin-top:8px;padding:6px 12px;font-size:10px;font-weight:bold;text-transform:uppercase;letter-spacing:0.05em}
.inv-pro-billto-t{width:100%;border-collapse:collapse;background:#f9fafb;border-bottom:1px solid #e5e7eb;page-break-inside:avoid}
.inv-pro-billto-t td{width:50%;vertical-align:top;padding:16px 28px}
.inv-pro-billto-label{font-size:10px;font-weight:bold;text-transform:uppercase;letter-spacing:0.1em;color:#9ca3af;margin-bottom:8px}
.inv-pro-billto-name{font-size:15px;font-weight:bold;color:#111827;margin-bottom:6px}
.inv-pro-billto-detail{font-size:12px;color:#6b7280;line-height:1.65}
.inv-pro-billto-detail em{font-style:italic;color:#4b5563}
.inv-pro-items{padding:16px 28px 14px}
.inv-pro-items-title{font-size:11px;font-weight:bold;text-transform:uppercase;letter-spacing:0.1em;color:#9ca3af;margin-bottom:14px}
.inv-pro-table{width:100%;border-collapse:collapse;table-layout:fixed}
.inv-pro-table thead{display:table-header-group}
.inv-pro-table thead th{text-align:left;padding:10px 8px;font-size:10px;font-weight:bold;text-transform:uppercase;letter-spacing:0.08em;color:#6b7280;background:#f9fafb;border-bottom:2px solid #e5e7eb;vertical-align:bottom}
.inv-pro-table thead th.inv-pro-th-sno{width:44px}
.inv-pro-table thead th.inv-pro-th-qty{text-align:center;width:46px}
.inv-pro-table thead th.inv-pro-th-num{text-align:right}
.inv-pro-table thead th.inv-pro-th-rate,.inv-pro-table thead th.inv-pro-th-amt{padding:10px 12px 10px 8px}
.inv-pro-table thead th.inv-pro-th-rate,.inv-pro-table tbody td.inv-pro-td-rate{width:10.5rem;max-width:10.5rem;text-align:right;font-variant-numeric:tabular-nums;box-sizing:border-box}
.inv-pro-table thead th.inv-pro-th-amt,.inv-pro-table tbody td.inv-pro-td-amt{width:11.5rem;max-width:11.5rem;text-align:right;font-variant-numeric:tabular-nums;font-weight:600;color:#111827;box-sizing:border-box;vertical-align:top}
.inv-pro-table tbody td{padding:10px 8px;font-size:13px;color:#374151;border-bottom:1px solid #f3f4f6}
.inv-pro-table tbody td.inv-pro-td-rate{padding:10px 12px 10px 8px;vertical-align:top}
.inv-pro-table tbody td.inv-pro-td-amt{padding:10px 12px 10px 8px}
.inv-pro-table tbody tr{page-break-inside:avoid}
.inv-pro-table tbody tr.even td{background:#fafafa}
.inv-pro-table tbody td.inv-pro-td-sno{text-align:left;color:#9ca3af;font-size:12px}
.inv-pro-table tbody td.inv-pro-td-qty{text-align:center;font-variant-numeric:tabular-nums}
.inv-pro-table tbody td.inv-pro-td-num{text-align:right;font-variant-numeric:tabular-nums}
.inv-pro-totals-wrap{width:100%;padding:0 28px 16px;page-break-inside:avoid}
.inv-pro-totals-full{width:100%;border-collapse:collapse;table-layout:fixed}
.inv-pro-totals-full td.inv-pro-tlbl{text-align:left;color:#6b7280;padding:5px 8px 5px 0;vertical-align:baseline}
.inv-pro-totals-full td.inv-pro-tval{text-align:right;font-weight:600;font-variant-numeric:tabular-nums;padding:5px 12px 5px 8px;width:11.5rem;max-width:11.5rem;white-space:nowrap;vertical-align:baseline;box-sizing:border-box}
.inv-pro-totals-full tr.inv-pro-tfinal td{border-top:2px solid #e5e7eb;padding-top:10px;font-size:17px;font-weight:bold;color:#111827}
.inv-pro-totals-full tr.inv-pro-tfinal td.inv-pro-tval{font-size:17px}
.inv-pro-payments{padding:14px 28px;background:#f0fdf4;border-top:1px solid #dcfce7;border-bottom:1px solid #e5e7eb;page-break-inside:avoid}
.inv-pro-payments-title{font-size:10px;font-weight:bold;text-transform:uppercase;letter-spacing:0.1em;color:#166534;margin-bottom:10px}
.inv-pro-payment-t{width:100%;border-collapse:collapse;font-size:12px;color:#374151;table-layout:fixed}
.inv-pro-payment-t td{padding:4px 0;vertical-align:top}
.inv-pro-payment-t td.amt{text-align:right;font-weight:bold;font-variant-numeric:tabular-nums;width:11.5rem;max-width:11.5rem;white-space:nowrap;padding:4px 12px 4px 8px;box-sizing:border-box}
.inv-pro-balance-outer{width:100%;padding:0 28px 16px;page-break-inside:avoid}
.inv-pro-balance-t{width:100%;border-collapse:separate;border-spacing:0;border:1px solid #e5e7eb;border-radius:8px}
.inv-pro-balance-t td{padding:14px 18px;vertical-align:middle}
.inv-pro-balance-t td.amt{text-align:right;font-size:21px;font-weight:bold;font-variant-numeric:tabular-nums;width:11.5rem;max-width:11.5rem;padding:14px 12px 14px 8px;box-sizing:border-box;white-space:nowrap}
.inv-pro-balance-label{font-size:13px;font-weight:600;color:#374151}
.inv-pro-balance-paid{font-size:11px;color:#6b7280;margin-top:4px}
.inv-pro-footer-t{width:100%;border-collapse:collapse;border-top:1px solid #e5e7eb;page-break-inside:avoid}
.inv-pro-footer-t td{padding:16px 28px;vertical-align:top}
.inv-pro-footer-t td.brand{text-align:right}
.inv-pro-footer-note{font-size:12px;color:#6b7280;line-height:1.5}
.inv-pro-footer-powered{font-size:10px;font-weight:600;color:#9ca3af;margin-bottom:4px}
.inv-pro-footer-brand{font-size:11px;font-weight:600;color:#9ca3af}
.inv-pro-division-custom{color:{{ $divColorDisplay }}}
.inv-pro-status-custom{background:{{ $statusBg }};color:{{ $statusColor }}}
.inv-pro-total-custom{color:{{ $totalAmountColor }}}
.inv-pro-balance-custom{background:{{ $statusBg }};border-color:{{ $statusBorder }}}
.inv-pro-balance-amt-custom{color:{{ $statusColor }}}
.inv-pro-empty{text-align:center;color:#9ca3af;padding:20px}
</style>
</head>
<body>
<div class="inv-pro">
<table class="inv-pro-header-t" cellspacing="0" cellpadding="0"><tr>
  <td class="brand">
    <div class="inv-pro-company">{{ $cs['company_name'] }}</div>
    <div class="inv-pro-division inv-pro-division-custom">{{ $inv['division_name'] ?? '' }}</div>
    <div class="inv-pro-contact">
      {!! nl2br(e($cs['address'])) !!}<br>
      {{ $cs['email'] }} · {{ $cs['phone'] }}
      @if (floatval($inv['gst_amount'] ?? 0) > 0)
        <br><strong>GSTIN: {{ $cs['gstin'] }}</strong>
      @endif
    </div>
  </td>
  <td class="meta">
    <div class="inv-pro-doctype">{{ floatval($inv['gst_amount'] ?? 0) > 0 ? 'Tax Invoice' : 'Invoice' }}</div>
    <div class="inv-pro-number">{{ $inv['invoice_number'] ?? '' }}</div>
    <div class="inv-pro-date">Date: {{ \Illuminate\Support\Carbon::parse($inv['created_at'] ?? now())->format('d M Y') }}</div>
    @if ($jobNumber)
      <div class="inv-pro-job">Job: {{ $jobNumber }}</div>
    @endif
    <div class="inv-pro-status inv-pro-status-custom">{{ $psLabel }}</div>
  </td>
</tr></table>

<table class="inv-pro-billto-t" cellspacing="0" cellpadding="0"><tr>
  <td>
    <div class="inv-pro-billto-label">Bill To</div>
    <div class="inv-pro-billto-name">{{ $inv['customer_name'] ?? '' }}</div>
    <div class="inv-pro-billto-detail">
      @if (!empty($inv['mobile']))
        {{ $inv['mobile'] }}<br>
      @endif
      @if (!empty($inv['mobile2']))
        {{ $inv['mobile2'] }}<br>
      @endif
      @if (!empty($inv['customer_email']))
        {{ $inv['customer_email'] }}<br>
      @endif
      @if (!empty($inv['area']))
        {{ $inv['area'] }}<br>
      @endif
      @if (!empty($inv['address']))
        {{ $inv['address'] }}
      @endif
    </div>
  </td>
  <td>
    <div class="inv-pro-billto-label">Payment Details</div>
    <div class="inv-pro-billto-detail">
      Mode: {{ $paymentModeLbl }}<br>
      Created by: {{ $createdByName }}
      @if (!empty($inv['notes']))
        <br><em>{{ $inv['notes'] }}</em>
      @endif
    </div>
  </td>
</tr></table>

<div class="inv-pro-items">
  <div class="inv-pro-items-title">Items &amp; Services</div>
  <table class="inv-pro-table" cellspacing="0" cellpadding="0">
    <thead><tr>
      <th class="inv-pro-th-sno">S.No.</th>
      <th>Description</th>
      <th class="inv-pro-th-qty">Qty</th>
      <th class="inv-pro-th-rate">Rate</th>
      <th class="inv-pro-th-amt">Amount</th>
    </tr></thead>
    <tbody>
    @foreach ($items as $item)
    <tr class="{{ ($loop->iteration % 2 === 0) ? 'even' : '' }}">
      <td class="inv-pro-td-sno">{{ $loop->iteration }}</td>
      <td>{{ $item['item_name'] ?? '' }}</td>
      <td class="inv-pro-td-qty">{{ (int) ($item['qty'] ?? 0) }}</td>
      <td class="inv-pro-td-rate">{{ $money($item['selling_price'] ?? 0) }}</td>
      <td class="inv-pro-td-amt">{{ $money($item['total'] ?? 0) }}</td>
    </tr>
    @endforeach
    @if (empty($items))
    <tr><td colspan="5" class="inv-pro-empty">No items</td></tr>
    @endif
    </tbody>
  </table>
</div>

<div class="inv-pro-totals-wrap">
<table class="inv-pro-totals-full" cellspacing="0" cellpadding="0">
  <tr><td class="inv-pro-tlbl">Subtotal</td><td class="inv-pro-tval">{{ $money($inv['subtotal'] ?? 0) }}</td></tr>
  @if (($inv['gst_amount'] ?? 0) > 0)
    <tr><td class="inv-pro-tlbl">GST</td><td class="inv-pro-tval">{{ $money($inv['gst_amount'] ?? 0) }}</td></tr>
  @endif
  <tr class="inv-pro-tfinal"><td class="inv-pro-tlbl">Total</td><td class="inv-pro-tval inv-pro-total-custom">{{ $money($inv['final_total'] ?? 0) }}</td></tr>
</table>
</div>

@if (!empty($payments))
<div class="inv-pro-payments">
  <div class="inv-pro-payments-title">Payments Received</div>
  @foreach ($payments as $p)
  <table class="inv-pro-payment-t" cellspacing="0" cellpadding="0"><tr>
    <td>
      @if (!empty($p['created_at']))
        {{ \Illuminate\Support\Carbon::parse($p['created_at'])->format('d M Y') }}
      @else
        —
      @endif
      · {{ $pmLabels[$p['payment_mode'] ?? ''] ?? ucfirst((string) ($p['payment_mode'] ?? '')) }}
      · {{ ucfirst((string) ($p['payment_type'] ?? '')) }}
    </td>
    <td class="amt">{{ $money($p['amount'] ?? 0) }}</td>
  </tr></table>
  @endforeach
</div>
@endif

<div class="inv-pro-balance-outer">
<table class="inv-pro-balance-t inv-pro-balance-custom" cellspacing="0" cellpadding="0"><tr>
  <td>
    <div class="inv-pro-balance-label">{{ $paymentStatus === 'paid' ? 'Fully Paid' : ($paymentStatus === 'partial' ? 'Remaining Balance' : 'Amount Due') }}</div>
    @if (($inv['amount_paid'] ?? 0) > 0)
      <div class="inv-pro-balance-paid">Paid: {{ $money($inv['amount_paid'] ?? 0) }}</div>
    @endif
  </td>
  <td class="amt inv-pro-balance-amt-custom">{{ $paymentStatus === 'paid' ? $money($inv['final_total'] ?? 0) : $money($inv['balance'] ?? 0) }}</td>
</tr></table>
</div>

<table class="inv-pro-footer-t" cellspacing="0" cellpadding="0"><tr>
  <td><div class="inv-pro-footer-note">{{ $cs['invoice_footer'] }}</div></td>
  <td class="brand">
    <div class="inv-pro-footer-powered">Powered by FlowOS</div>
    <div class="inv-pro-footer-brand">{{ $cs['company_name'] }}</div>
  </td>
</tr></table>
</div>
</body>
</html>
