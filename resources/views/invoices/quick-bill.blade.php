@extends('layouts.shell', [
    'mobileNavActive' => $mobileNavActive,
])

@section('title', 'Quick Bill — SST Ventures OS')

@section('content')
    <div class="space-y-6">
        @include('admin.partials.breadcrumb', [
            'breadcrumbRootUrl' => $breadcrumbRootUrl,
            'breadcrumbRootLabel' => $breadcrumbRootLabel,
            'segments' => [
                ['label' => 'Invoices', 'url' => route('invoices.index')],
                ['label' => 'Quick Bill'],
            ],
        ])

        @if (session('error'))
            <div class="rounded-lg border border-red-500/35 bg-red-500/10 px-4 py-3 text-[13px] text-red-100" role="alert">
                {{ session('error') }}
            </div>
        @endif

        <header class="border-b border-[var(--border)] pb-4">
            <h1 class="text-lg font-bold text-[var(--text)]">Quick Bill</h1>
            <p class="mt-1 text-[12px] text-[var(--muted)]">GC walk-in · Instant invoice</p>
        </header>

        <form method="post" action="{{ route('invoices.quick-bill.store') }}" id="billForm" class="space-y-6">
            @csrf

            <div class="grid gap-6 lg:grid-cols-[1fr_min(100%,320px)] lg:items-start">
                <div class="space-y-6">
                    <section class="rounded-2xl border border-[var(--border)] bg-[var(--surface)] p-5 shadow-sm">
                        <h2 class="text-[13px] font-bold text-[var(--text)]">Customer</h2>
                        <p class="mt-1 text-[11px] text-[var(--muted)]">Name required · Mobile links to existing record when it matches</p>
                        <div class="mt-4 grid gap-4 sm:grid-cols-2">
                            <div>
                                <label class="mb-1 block text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Name <span class="text-red-400">*</span></label>
                                <input type="text" name="cust_name" value="{{ old('cust_name') }}" required autofocus class="w-full rounded-xl border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px] text-[var(--text)] outline-none focus:border-[var(--accent)]" placeholder="e.g. Ravi Kumar">
                            </div>
                            <div>
                                <label class="mb-1 block text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Mobile</label>
                                <input type="text" name="cust_mobile" value="{{ old('cust_mobile') }}" maxlength="15" class="w-full rounded-xl border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px] text-[var(--text)] outline-none focus:border-[var(--accent)]" placeholder="10-digit number">
                            </div>
                        </div>
                    </section>

                    <section class="rounded-2xl border border-[var(--border)] bg-[var(--surface)] p-5 shadow-sm">
                        <h2 class="text-[13px] font-bold text-[var(--text)]">Items / Services</h2>
                        <p class="mt-1 text-[11px] text-[var(--muted)]">Vendor cost is internal only — not printed on the customer PDF</p>
                        <div class="mt-3 rounded-xl border border-amber-500/25 bg-amber-500/10 px-3 py-2 text-[11px] leading-relaxed text-amber-100/95">
                            Vendor fields are optional; accountant can fill later.
                        </div>

                        <div class="-mx-2 mt-4 flowos-data-table__scroll">
                            <table class="w-full min-w-[640px] border-collapse text-[12px]" id="itemsTable">
                                <thead>
                                    <tr class="border-b border-[var(--border)] text-left text-[10px] font-bold uppercase tracking-wide text-[var(--muted)]">
                                        <th class="px-2 py-2">Item</th>
                                        <th class="w-16 px-2 py-2">Qty</th>
                                        <th class="w-24 px-2 py-2">Sell ₹</th>
                                        <th class="w-28 px-2 py-2">Vendor</th>
                                        <th class="w-24 px-2 py-2">Cost ₹</th>
                                        <th class="w-20 px-2 py-2 text-right">Line</th>
                                        <th class="w-10 px-2 py-2"></th>
                                    </tr>
                                </thead>
                                <tbody id="itemsBody">
                                    <tr class="item-row border-b border-[var(--border)]/50">
                                        <td class="px-2 py-2 align-top">
                                            <input type="text" name="item_name[]" required class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-2 py-1.5 text-[12px]" placeholder="Item or service">
                                        </td>
                                        <td class="px-2 py-2 align-top">
                                            <input type="number" name="item_qty[]" value="1" min="1" class="qty-input w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-2 py-1.5 text-center text-[12px]">
                                        </td>
                                        <td class="px-2 py-2 align-top">
                                            <input type="number" name="item_price[]" min="0" step="0.01" class="price-input w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-2 py-1.5 text-[12px]">
                                        </td>
                                        <td class="px-2 py-2 align-top">
                                            <input type="text" name="item_vendor[]" class="w-full rounded-lg border border-amber-500/20 bg-amber-500/5 px-2 py-1.5 text-[12px]" placeholder="Vendor">
                                        </td>
                                        <td class="px-2 py-2 align-top">
                                            <input type="number" name="item_cost[]" min="0" step="0.01" class="cost-input w-full rounded-lg border border-amber-500/20 bg-amber-500/5 px-2 py-1.5 text-[12px]">
                                        </td>
                                        <td class="item-total-cell px-2 py-2 text-right align-middle text-[12px] font-bold text-[var(--accent)]">₹0</td>
                                        <td class="px-2 py-2 align-middle">
                                            <button type="button" class="remove-row rounded p-1 text-[var(--muted)] hover:bg-red-500/15 hover:text-red-300" aria-label="Remove row">✕</button>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        <button type="button" id="addRowBtn" class="mt-3 w-full rounded-xl border border-dashed border-[var(--accent-border)] bg-transparent py-2 text-[12px] font-semibold text-[var(--accent)] hover:bg-[var(--accent)]/10">
                            + Add item
                        </button>
                    </section>

                    <section class="rounded-2xl border border-[var(--border)] bg-[var(--surface)] p-5 shadow-sm">
                        <h2 class="text-[13px] font-bold text-[var(--text)]">Payment &amp; GST</h2>
                        <p class="mt-3 mb-2 text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Payment mode</p>
                        <div class="grid grid-cols-2 gap-2 sm:grid-cols-4" id="payToggle">
                            @foreach ([['cash', 'Cash'], ['gpay', 'GPay'], ['neft', 'NEFT'], ['n_a', 'N/A']] as [$val, $label])
                                <label class="pay-btn flex cursor-pointer flex-col items-center rounded-xl border px-2 py-3 text-center transition {{ old('payment_mode', 'cash') === $val ? 'border-[var(--accent)] bg-[var(--accent)]/15 ring-1 ring-[var(--accent-border)]' : 'border-[var(--border)] bg-[var(--surface2)] hover:border-[var(--accent-border)]' }}">
                                    <input type="radio" name="payment_mode" value="{{ $val }}" class="sr-only" {{ old('payment_mode', 'cash') === $val ? 'checked' : '' }}>
                                    <span class="text-[11px] font-bold">{{ $label }}</span>
                                </label>
                            @endforeach
                        </div>

                        <label class="mt-5 flex cursor-pointer items-center justify-between rounded-xl border border-[var(--border)] bg-[var(--surface2)] px-4 py-3">
                            <span>
                                <span class="block text-[13px] font-semibold text-[var(--text)]">GST @ 18%</span>
                                <span class="text-[11px] text-[var(--muted)]">CGST 9% + SGST 9%</span>
                            </span>
                            <input type="checkbox" name="gst_enabled" value="1" id="gstCheck" class="peer sr-only" {{ old('gst_enabled') ? 'checked' : '' }}>
                            <span class="relative h-[22px] w-[42px] shrink-0 rounded-full bg-[var(--border)] transition peer-checked:bg-emerald-500 after:absolute after:left-[3px] after:top-[3px] after:h-4 after:w-4 after:rounded-full after:bg-white after:transition peer-checked:after:translate-x-5"></span>
                        </label>

                        <div class="mt-4">
                            <label class="mb-1 block text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Notes (optional)</label>
                            <input type="text" name="notes" value="{{ old('notes') }}" class="w-full rounded-xl border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px]" placeholder="e.g. Exchange item">
                        </div>
                    </section>
                </div>

                <aside class="lg:sticky lg:top-24">
                    <div class="rounded-2xl border border-cyan-500/25 bg-gradient-to-br from-cyan-500/10 to-[var(--surface)] p-5 shadow-sm">
                        <div class="flex items-center gap-3 border-b border-cyan-500/15 pb-4">
                            <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-gradient-to-br from-[var(--accent-secondary)] to-[var(--accent)] text-neutral-900">
                                <x-flowos-icon name="file-text" class="h-5 w-5" />
                            </div>
                            <div>
                                <p class="text-[14px] font-extrabold text-[var(--text)]">Bill summary</p>
                                <p class="text-[11px] text-[var(--muted)]">Live total</p>
                            </div>
                        </div>
                        <div class="mt-4 rounded-xl border border-cyan-500/20 bg-cyan-500/5 py-6 text-center">
                            <p class="text-[10px] font-bold uppercase tracking-wider text-[var(--muted)]">Total amount</p>
                            <p class="mt-2 text-3xl font-extrabold tabular-nums text-emerald-200"><span class="text-xl text-[var(--muted)]">₹</span><span id="sTotal">0</span></p>
                        </div>
                        <div class="mt-4 space-y-2 text-[12px]">
                            <div class="flex justify-between rounded-lg bg-[var(--surface2)]/80 px-3 py-2">
                                <span class="text-[var(--muted)]">Subtotal</span>
                                <span id="sSubtotal" class="font-semibold tabular-nums text-[var(--text)]">₹0</span>
                            </div>
                            <div id="gstRow" class="{{ old('gst_enabled') ? 'flex' : 'hidden' }} justify-between rounded-lg bg-[var(--surface2)]/80 px-3 py-2">
                                <span class="text-[var(--muted)]">GST (18%)</span>
                                <span id="sGst" class="font-semibold tabular-nums text-amber-200">₹0</span>
                            </div>
                            <div id="profitRow" class="hidden justify-between rounded-lg bg-[var(--surface2)]/80 px-3 py-2">
                                <span class="text-[var(--muted)]">Profit (internal)</span>
                                <span id="sProfit" class="font-semibold tabular-nums">₹0</span>
                            </div>
                            <div class="flex justify-between rounded-lg bg-[var(--surface2)]/80 px-3 py-2">
                                <span class="text-[var(--muted)]">Payment</span>
                                <span id="sPayMode" class="font-semibold text-[var(--text)]">Cash</span>
                            </div>
                        </div>
                        <p class="mt-3 text-center text-[10px] text-[var(--muted)]" id="itemCount">0 items</p>
                        <button type="submit" class="mt-4 flex w-full items-center justify-center gap-2 rounded-xl bg-gradient-to-r from-[var(--accent-secondary)] to-[var(--accent)] py-3.5 text-[14px] font-extrabold text-neutral-900 shadow-lg transition hover:brightness-105">
                            Bill &amp; continue
                        </button>
                    </div>
                </aside>
            </div>
        </form>
    </div>

    @push('scripts')
        <script>
            (function () {
                const fmt = (n) =>
                    new Intl.NumberFormat('en-IN', { minimumFractionDigits: 0, maximumFractionDigits: 2 }).format(n);

                function recalc() {
                    let subtotal = 0,
                        vendorTotal = 0,
                        count = 0;
                    document.querySelectorAll('.item-row').forEach((row) => {
                        const qty = parseFloat(row.querySelector('.qty-input')?.value) || 0;
                        const price = parseFloat(row.querySelector('.price-input')?.value) || 0;
                        const cost = parseFloat(row.querySelector('.cost-input')?.value) || 0;
                        const line = qty * price;
                        subtotal += line;
                        vendorTotal += qty * cost;
                        if (qty > 0 && price > 0) count++;
                        const cell = row.querySelector('.item-total-cell');
                        if (cell) cell.textContent = '₹' + fmt(line);
                    });

                    const gstOn = document.getElementById('gstCheck')?.checked;
                    const gst = gstOn ? subtotal * 0.18 : 0;
                    const final = subtotal + gst;
                    const profit = subtotal - vendorTotal;
                    const margin = vendorTotal > 0 ? ((profit / vendorTotal) * 100).toFixed(1) : null;

                    document.getElementById('sSubtotal').textContent = '₹' + fmt(subtotal);
                    document.getElementById('sGst').textContent = '₹' + fmt(gst);
                    document.getElementById('sTotal').textContent = fmt(final);

                    const profitRow = document.getElementById('profitRow');
                    const profitEl = document.getElementById('sProfit');
                    if (vendorTotal > 0) {
                        profitRow.classList.remove('hidden');
                        profitRow.classList.add('flex');
                        profitEl.textContent = '₹' + fmt(profit) + (margin ? '  (' + margin + '%)' : '');
                        profitEl.style.color = profit >= 0 ? '#6ee7b7' : '#fca5a5';
                    } else {
                        profitRow.classList.add('hidden');
                        profitRow.classList.remove('flex');
                    }

                    const gstRow = document.getElementById('gstRow');
                    if (gstOn) {
                        gstRow.classList.remove('hidden');
                        gstRow.classList.add('flex');
                    } else {
                        gstRow.classList.add('hidden');
                        gstRow.classList.remove('flex');
                    }

                    document.getElementById('itemCount').textContent = count + ' item' + (count !== 1 ? 's' : '');
                }

                function attachRow(row) {
                    row.querySelectorAll('input').forEach((i) => i.addEventListener('input', recalc));
                    row.querySelector('.remove-row')?.addEventListener('click', function () {
                        if (document.querySelectorAll('.item-row').length > 1) {
                            row.remove();
                            recalc();
                        }
                    });
                }

                document.querySelectorAll('.item-row').forEach(attachRow);

                document.getElementById('addRowBtn')?.addEventListener('click', function () {
                    const tbody = document.getElementById('itemsBody');
                    const tr = document.createElement('tr');
                    tr.className = 'item-row border-b border-[var(--border)]/50';
                    tr.innerHTML =
                        '<td class="px-2 py-2 align-top"><input type="text" name="item_name[]" class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-2 py-1.5 text-[12px]" placeholder="Item"></td>' +
                        '<td class="px-2 py-2 align-top"><input type="number" name="item_qty[]" value="1" min="1" class="qty-input w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-2 py-1.5 text-center text-[12px]"></td>' +
                        '<td class="px-2 py-2 align-top"><input type="number" name="item_price[]" min="0" step="0.01" class="price-input w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-2 py-1.5 text-[12px]"></td>' +
                        '<td class="px-2 py-2 align-top"><input type="text" name="item_vendor[]" class="w-full rounded-lg border border-amber-500/20 bg-amber-500/5 px-2 py-1.5 text-[12px]" placeholder="Vendor"></td>' +
                        '<td class="px-2 py-2 align-top"><input type="number" name="item_cost[]" min="0" step="0.01" class="cost-input w-full rounded-lg border border-amber-500/20 bg-amber-500/5 px-2 py-1.5 text-[12px]"></td>' +
                        '<td class="item-total-cell px-2 py-2 text-right align-middle text-[12px] font-bold text-[var(--accent)]">₹0</td>' +
                        '<td class="px-2 py-2 align-middle"><button type="button" class="remove-row rounded p-1 text-[var(--muted)] hover:bg-red-500/15 hover:text-red-300" aria-label="Remove row">✕</button></td>';
                    tbody.appendChild(tr);
                    attachRow(tr);
                    tr.querySelector('input')?.focus();
                    recalc();
                });

                document.getElementById('gstCheck')?.addEventListener('change', recalc);

                document.querySelectorAll('input[name="payment_mode"]').forEach((radio) => {
                    radio.addEventListener('change', function () {
                        const labels = { cash: 'Cash', gpay: 'GPay', neft: 'NEFT', n_a: 'N/A' };
                        document.getElementById('sPayMode').textContent = labels[this.value] || this.value;
                        document.querySelectorAll('.pay-btn').forEach((el) => {
                            el.classList.remove('border-[var(--accent)]', 'bg-[var(--accent)]/15', 'ring-1', 'ring-[var(--accent-border)]');
                            el.classList.add('border-[var(--border)]', 'bg-[var(--surface2)]');
                        });
                        const lab = this.closest('.pay-btn');
                        if (lab) {
                            lab.classList.add('border-[var(--accent)]', 'bg-[var(--accent)]/15', 'ring-1', 'ring-[var(--accent-border)]');
                            lab.classList.remove('border-[var(--border)]', 'bg-[var(--surface2)]');
                        }
                    });
                });

                document.getElementById('billForm')?.addEventListener('submit', function (e) {
                    let ok = false;
                    document.querySelectorAll('.item-row').forEach((row) => {
                        const name = row.querySelector('input[name="item_name[]"]')?.value.trim();
                        const price = parseFloat(row.querySelector('.price-input')?.value) || 0;
                        if (name && price > 0) ok = true;
                    });
                    if (!ok) {
                        e.preventDefault();
                        alert('Please add at least one item with a selling price.');
                    }
                });

                recalc();
            })();
        </script>
    @endpush
@endsection
