@php
    $money = static fn ($n): string => '₹'.number_format((float) $n, 2);
    $created = $q->created_at ? \Illuminate\Support\Carbon::parse($q->created_at) : now();
    $validUntil = ! empty($q->valid_until) ? \Illuminate\Support\Carbon::parse($q->valid_until) : null;
    $validityNote = $validUntil
        ? 'Valid until '.$validUntil->format('d M Y')
        : 'Valid for 7 days from date of quotation';
@endphp
@extends('layouts.public')

@section('title', 'CCTV Quotation '.$q->estimate_no.' — '.($company['company_name'] ?? 'SST Ventures'))

@push('styles')
    <style>
        .cctv-share-wrap{font-family:'Plus Jakarta Sans',system-ui,sans-serif;padding:24px;max-width:848px;margin:0 auto;}
        .cctv-share-bar{display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:12px;margin-bottom:20px;padding:16px 24px;border-radius:var(--radius-md,12px);border:1px solid var(--border);background:var(--surface);box-shadow:var(--shadow-1);}
        .cctv-share-bar-title{font-size:14px;font-weight:700;color:var(--text);}
        .cctv-btn-pdf{display:inline-flex;align-items:center;gap:8px;padding:10px 20px;border-radius:8px;font-size:13px;font-weight:700;background:#25D366;color:#fff;border:none;cursor:pointer;font-family:inherit;}
        .cctv-btn-pdf:hover{background:#1ebe5d;}
        .cctv-inv{max-width:800px;margin:0 auto;background:var(--surface);border:1px solid var(--border);border-radius:var(--radius-sm,8px);overflow:hidden;}
        .cctv-inv-header{display:flex;justify-content:space-between;gap:20px;padding:24px 28px;border-bottom:1px solid var(--border);flex-wrap:wrap;}
        .cctv-inv-brand{flex:1;min-width:200px;}
        .cctv-inv-company{font-size:20px;font-weight:800;color:var(--text);}
        .cctv-inv-division{color:var(--accent);font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.06em;margin-top:4px;}
        .cctv-inv-contact{font-size:12px;color:var(--muted);margin-top:8px;line-height:1.5;}
        .cctv-inv-meta{text-align:right;}
        .cctv-inv-doctype{font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.1em;color:var(--muted);}
        .cctv-inv-number{font-size:22px;font-weight:800;color:var(--text);margin-top:4px;}
        .cctv-inv-date{font-size:12px;color:var(--muted);margin-top:6px;}
        .cctv-inv-status{display:inline-block;margin-top:10px;padding:6px 12px;font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.05em;border-radius:6px;background:{{ $sc['bg'] }};color:{{ $sc['color'] }};}
        .cctv-inv-billto{display:grid;grid-template-columns:1fr 1fr;gap:16px;padding:20px 28px;background:var(--surface2);border-bottom:1px solid var(--border);}
        @media(max-width:640px){.cctv-inv-billto{grid-template-columns:1fr;}}
        .cctv-inv-billto-label{font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.1em;color:var(--muted);margin-bottom:8px;}
        .cctv-inv-billto-name{font-size:15px;font-weight:700;color:var(--text);}
        .cctv-inv-billto-detail{font-size:12px;color:var(--muted);margin-top:4px;line-height:1.5;}
        .cctv-inv-items{padding:20px 28px 16px;}
        .cctv-inv-items-title{font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.1em;color:var(--muted);margin-bottom:14px;}
        .cctv-inv-table{width:100%;border-collapse:collapse;font-size:13px;}
        .cctv-inv-table thead th{text-align:left;padding:10px 8px;font-size:10px;font-weight:700;text-transform:uppercase;color:var(--muted);background:var(--surface2);border-bottom:2px solid var(--border);}
        .cctv-inv-table thead th.cctv-th-num{text-align:right;}
        .cctv-inv-table tbody td{padding:10px 8px;border-bottom:1px solid var(--border);color:var(--text);vertical-align:top;}
        .cctv-inv-table tbody td.cctv-td-sno{color:var(--muted);width:36px;}
        .cctv-inv-table tbody td.cctv-td-num{text-align:right;font-variant-numeric:tabular-nums;}
        .cctv-inv-totals{padding:0 28px 16px;}
        .cctv-inv-totals-table{width:100%;max-width:320px;margin-left:auto;border-collapse:collapse;font-size:13px;}
        .cctv-inv-totals-table td{padding:6px 0;}
        .cctv-inv-totals-table .cctv-tlbl{color:var(--muted);}
        .cctv-inv-totals-table .cctv-tval{text-align:right;font-weight:600;font-variant-numeric:tabular-nums;}
        .cctv-inv-totals-table .cctv-tfinal .cctv-tval{color:var(--text);font-size:17px;font-weight:800;padding-top:8px;border-top:2px solid var(--border);}
        .cctv-inv-payments{padding:16px 28px;background:rgba(16,185,129,.08);border-top:1px solid rgba(16,185,129,.25);border-bottom:1px solid var(--border);}
        .cctv-inv-payments-title{font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.1em;color:var(--green);margin-bottom:10px;}
        .cctv-inv-payment-row{display:flex;justify-content:space-between;padding:4px 0;font-size:13px;color:var(--text);}
        .cctv-inv-balance{display:flex;justify-content:space-between;align-items:center;padding:16px 28px;background:rgba(245,158,11,.12);border:1px solid rgba(245,158,11,.35);border-radius:0;margin:0 28px 20px;}
        .cctv-inv-balance-label{font-size:13px;font-weight:600;color:var(--text);}
        .cctv-inv-balance-paid{font-size:11px;color:var(--muted);margin-top:4px;}
        .cctv-inv-balance-amount{font-size:21px;font-weight:800;color:var(--amber);}
        .cctv-inv-footer{padding:16px 28px;border-top:1px solid var(--border);text-align:center;}
        .cctv-inv-footer-note{font-size:12px;color:var(--muted);line-height:1.6;}
        .cctv-inv-footer-brand{font-size:11px;font-weight:600;color:var(--muted);margin-top:8px;}
        @media print{
            .cctv-share-bar{display:none !important;}
            .flowos-public-page,body{background:#fff !important;}
            .cctv-share-wrap{padding:0;}
        }
        @media(max-width:640px){
            .cctv-inv-header,.cctv-inv-billto,.cctv-inv-items,.cctv-inv-totals,.cctv-inv-payments,.cctv-inv-balance,.cctv-inv-footer{padding-left:24px;padding-right:24px;}
        }
    </style>
@endpush

@section('content')
    <div class="cctv-share-wrap">
        <div class="cctv-share-bar">
            <span class="cctv-share-bar-title">{{ $company['company_name'] }} — CCTV Quotation {{ $q->estimate_no }}</span>
            <button type="button" class="cctv-btn-pdf" onclick="window.print()">Print / Save as PDF</button>
        </div>

        <div class="cctv-inv">
            <div class="cctv-inv-header">
                <div class="cctv-inv-brand">
                    <div class="cctv-inv-company">{{ $company['company_name'] }}</div>
                    <div class="cctv-inv-division">CCTV · IT Service · GC Division</div>
                    <div class="cctv-inv-contact">{!! nl2br(e($company['address'] ?? '')) !!} · {{ $company['phone'] ?? '' }}</div>
                </div>
                <div class="cctv-inv-meta">
                    <div class="cctv-inv-doctype">Quotation</div>
                    <div class="cctv-inv-number">{{ $q->estimate_no }}</div>
                    <div class="cctv-inv-date">Date: {{ $created->format('d M Y') }}</div>
                    <div class="cctv-inv-status">{{ $sc['label'] }}</div>
                </div>
            </div>

            <div class="cctv-inv-billto">
                <div>
                    <div class="cctv-inv-billto-label">Customer</div>
                    <div class="cctv-inv-billto-name">{{ $q->customer_name ?? '—' }}</div>
                    <div class="cctv-inv-billto-detail">
                        @if (! empty($q->mobile)){{ $q->mobile }}@endif
                        @if (! empty($q->area))@if (! empty($q->mobile)) · @endif{{ $q->area }}@endif
                    </div>
                </div>
                <div>
                    <div class="cctv-inv-billto-label">Job details</div>
                    <div class="cctv-inv-billto-name">{{ $q->job_number ?? '—' }}</div>
                    <div class="cctv-inv-billto-detail">{{ $q->service_type ?? '' }}</div>
                </div>
            </div>

            <div class="cctv-inv-items">
                <div class="cctv-inv-items-title">Items &amp; services</div>
                <table class="cctv-inv-table">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Description</th>
                            <th>Type</th>
                            <th class="cctv-th-num">Qty</th>
                            <th class="cctv-th-num">Rate</th>
                            <th class="cctv-th-num">Amount</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($items as $idx => $it)
                            <tr>
                                <td class="cctv-td-sno">{{ $idx + 1 }}</td>
                                <td>{{ $it['description'] }}</td>
                                <td>{{ ucfirst((string) ($it['item_type'] ?? 'equipment')) }}</td>
                                <td class="cctv-td-num">{{ $it['qty'] }}</td>
                                <td class="cctv-td-num">{{ $money($it['selling_price']) }}</td>
                                <td class="cctv-td-num">{{ $money((float) $it['qty'] * (float) $it['selling_price']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="cctv-inv-totals">
                <table class="cctv-inv-totals-table">
                    <tr><td class="cctv-tlbl">Subtotal</td><td class="cctv-tval">{{ $money($q->total_selling) }}</td></tr>
                    @if ((float) ($q->margin_amount ?? 0) > 0)
                        <tr><td class="cctv-tlbl">Margin ({{ $q->margin_pct }}%)</td><td class="cctv-tval text-emerald-600">{{ $money($q->margin_amount) }}</td></tr>
                    @endif
                    <tr class="cctv-tfinal"><td class="cctv-tlbl">Grand total</td><td class="cctv-tval">{{ $money($q->total_selling) }}</td></tr>
                </table>
            </div>

            <div class="cctv-inv-payments">
                <div class="cctv-inv-payments-title">Payment summary</div>
                <div class="cctv-inv-payment-row"><span>Advance received</span><span class="font-semibold text-emerald-600">{{ $money($q->advance) }}</span></div>
                <div class="cctv-inv-payment-row"><span>Balance due</span><span class="font-bold text-amber-600">{{ $money($q->balance) }}</span></div>
            </div>

            <div class="cctv-inv-balance">
                <div>
                    <div class="cctv-inv-balance-label">Amount due</div>
                    <div class="cctv-inv-balance-paid">{{ $validityNote }}</div>
                </div>
                <div class="cctv-inv-balance-amount">{{ $money($q->balance) }}</div>
            </div>

            @if (! empty($q->notes))
                <div class="cctv-inv-items pb-4 pt-0">
                    <div class="cctv-inv-items-title">Notes</div>
                    <div class="text-[13px] leading-relaxed text-slate-700">{{ $q->notes }}</div>
                </div>
            @endif

            <div class="cctv-inv-footer">
                <div class="cctv-inv-footer-note">Thank you for considering {{ $company['company_name'] }}. We look forward to serving you.</div>
                <div class="cctv-inv-footer-brand">{{ $company['company_name'] }}</div>
            </div>
        </div>
    </div>
@endsection

@if ($isPrint ?? false)
    @push('scripts')
        <script>window.addEventListener('load',function(){window.print();});</script>
    @endpush
@endif
