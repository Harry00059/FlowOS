@extends('layouts.shell', [
    'mobileNavActive' => $mobileNavActive,
])

@section('title', 'AI margin aligner calculator — CCTV quotation — SST Ventures OS')

@section('content')
    <div class="space-y-6">
        @include('admin.partials.breadcrumb', [
            'breadcrumbRootUrl' => $breadcrumbRoot,
            'breadcrumbRootLabel' => 'Home',
            'segments' => [
                ['label' => 'CCTV quotations', 'url' => route('cctv-quotations.index')],
                ['label' => 'New quotation'],
            ],
        ])

        <div class="flex flex-col gap-3 border-b border-[var(--border)] pb-5 sm:flex-row sm:items-start sm:justify-between">
            <div class="flex items-start gap-3">
                <a
                    href="{{ route('cctv-quotations.index') }}"
                    class="mt-0.5 flex h-9 w-9 shrink-0 items-center justify-center rounded-lg border border-[var(--border)] bg-[var(--surface)] text-[var(--muted)] no-underline transition hover:border-violet-500 hover:text-violet-400"
                    aria-label="Back"
                >
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="15 18 9 12 15 6"/></svg>
                </a>
                <div>
                    @include('admin.partials.page_heading', [
                        'title' => 'AI margin aligner calculator',
                        'subtitle' => 'CCTV installation · GC division · smart margin pricing',
                    ])
                </div>
            </div>
        </div>

        @if (session('error'))
            <div class="rounded-xl border border-red-500/30 bg-red-500/10 px-4 py-3 text-[13px] text-red-200" role="alert">
                {{ session('error') }}
            </div>
        @endif

        @if (! $hasTable)
            <div class="rounded-xl border border-amber-500/30 bg-amber-500/10 px-5 py-4 text-[13px] text-amber-100" role="status">
                The CCTV quotation tables are missing. Run <code class="rounded bg-black/20 px-1.5 py-0.5 text-[12px]">php artisan migrate</code>.
            </div>
        @else
            <form method="post" action="{{ route('cctv-quotations.store') }}" id="quoteForm" class="grid gap-6 lg:grid-cols-[1fr_320px] lg:items-start">
                @csrf
                <input type="hidden" name="customer_id" id="csHidden" value="{{ (int) $customerId }}">
                <input type="hidden" name="job_id" value="{{ $preJob ? (int) $preJob->id : '' }}">
                <input type="hidden" name="division_id" value="{{ (int) $gcDivisionId }}">

                <div class="space-y-5">
                    <div class="rounded-2xl border border-[var(--border)] bg-[var(--surface)] p-5">
                        <h2 class="text-[11px] font-bold uppercase tracking-wider text-[var(--muted)]">Customer &amp; job</h2>
                        @if ($customerId > 0)
                            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                                <div>
                                    <label class="block text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Customer</label>
                                    <input type="text" class="mt-1 w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2 text-[14px] text-[var(--text)]" value="{{ $customerName }}" readonly disabled>
                                </div>
                                @if ($preJob)
                                    <div>
                                        <label class="block text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Job</label>
                                        <input type="text" class="mt-1 w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2 text-[14px] text-[var(--text)]" value="{{ $preJob->job_number ?? '' }} — {{ $preJob->service_type ?? '' }}" readonly disabled>
                                    </div>
                                @endif
                            </div>
                        @else
                            <div class="mt-4">
                                <label class="block text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Customer <span class="text-red-400">*</span></label>
                                <div class="relative mt-1">
                                    <input type="text" id="csInput" class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2 text-[14px] text-[var(--text)]" placeholder="Search by name or mobile…" autocomplete="off">
                                    <div id="csResults" class="absolute left-0 right-0 z-[200] mt-1 hidden max-h-48 overflow-y-auto rounded-lg border border-[var(--border)] bg-[var(--surface2)] shadow-lg"></div>
                                </div>
                                <div id="csSelected" class="mt-3 hidden rounded-lg border border-violet-500/30 bg-violet-500/10 px-3 py-2 text-[13px] text-violet-100">
                                    <span id="csName"></span>
                                    <button type="button" class="ml-2 text-[12px] text-[var(--muted)] hover:text-[var(--text)]" onclick="clearCustomer()">Clear</button>
                                </div>
                            </div>
                        @endif
                    </div>

                    <div class="rounded-2xl border border-[var(--border)] bg-[var(--surface)] p-5">
                        <h2 class="text-[11px] font-bold uppercase tracking-wider text-[var(--muted)]">Target profit %</h2>
                        <p class="mt-1 text-[12px] text-[var(--muted)]">Margin engine distributes selling prices to reach this target on equipment cost.</p>
                        <input type="number" name="target_profit" id="targetProfit" class="mt-3 w-full max-w-[200px] rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2 text-[14px] text-[var(--text)]" min="0" max="100" step="0.5" value="20" oninput="recalc()">
                    </div>

                    <div class="rounded-2xl border border-[var(--border)] bg-[var(--surface)] p-5">
                        <h2 class="text-[11px] font-bold uppercase tracking-wider text-[var(--muted)]">Line items</h2>
                        <p class="mt-1 text-[12px] text-[var(--muted)]">Enter vendor price per unit. Live preview uses the same margin engine as save (floor/ceiling + history when available).</p>

                        <div class="mt-4 grid grid-cols-2 text-[10px] font-bold uppercase tracking-wide text-[var(--muted)] sm:grid-cols-[minmax(0,2fr)_72px_88px_88px_72px_36px] sm:gap-2">
                            <span class="col-span-2 sm:col-span-1">Item</span>
                            <span>Qty</span>
                            <span>Vendor ₹</span>
                            <span class="hidden sm:inline">Est. sell</span>
                            <span class="hidden sm:inline">Margin</span>
                            <span class="hidden sm:inline"></span>
                        </div>

                        <div id="itemsContainer" class="mt-2 space-y-2">
                            <div class="item-row item-template grid grid-cols-2 gap-2 sm:grid-cols-[minmax(0,2fr)_72px_88px_88px_72px_36px] sm:items-end">
                                <input type="text" name="item_name[]" class="item-name col-span-2 rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-2 py-1.5 text-[13px] text-[var(--text)] sm:col-span-1" placeholder="e.g. 2MP Dome Camera" required autocomplete="off">
                                <input type="number" name="item_qty[]" class="item-qty rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-2 py-1.5 text-[13px]" min="0.1" step="0.1" value="1" oninput="recalc()">
                                <input type="number" name="item_vendor[]" class="item-vendor rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-2 py-1.5 text-[13px]" min="0" step="0.01" placeholder="0" oninput="recalc()">
                                <span class="item-est hidden text-[12px] font-semibold text-[var(--muted)] sm:block" data-field="est">—</span>
                                <span class="item-headroom hidden text-[12px] font-semibold text-[var(--muted)] sm:block" data-field="headroom">—</span>
                                <button type="button" class="flex h-9 w-9 items-center justify-center rounded-lg border border-[var(--border)] bg-[var(--surface2)] text-[var(--muted)] hover:border-red-500/40 hover:text-red-300" onclick="removeRow(this)" title="Remove">×</button>
                            </div>
                        </div>
                        <button type="button" class="mt-3 w-full rounded-lg border border-dashed border-[var(--border)] py-2 text-[12px] font-semibold text-[var(--muted)] hover:border-violet-500/40 hover:text-violet-200" onclick="addRow()">+ Add item</button>
                    </div>

                    <div class="rounded-2xl border border-[var(--border)] bg-[var(--surface)] p-5">
                        <h2 class="text-[11px] font-bold uppercase tracking-wider text-[var(--muted)]">Advance &amp; validity</h2>
                        <div class="mt-4 grid gap-4 md:grid-cols-3">
                            <div>
                                <label class="block text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Advance (₹)</label>
                                <input type="number" name="advance" id="advanceInput" class="mt-1 w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2 text-[14px]" min="0" step="0.01" value="0" oninput="recalc()">
                            </div>
                            <div>
                                <label class="block text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Valid until</label>
                                <input type="date" name="valid_until" class="mt-1 w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2 text-[14px]" value="{{ now()->addDays(14)->format('Y-m-d') }}">
                            </div>
                            <div>
                                <label class="block text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Notes</label>
                                <input type="text" name="notes" class="mt-1 w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2 text-[14px]" placeholder="Special instructions…">
                            </div>
                        </div>
                    </div>

                    <div class="flex flex-wrap gap-3">
                        <button type="submit" class="rounded-xl bg-gradient-to-r from-[#FFEE32] to-amber-600 px-6 py-3 text-[14px] font-bold text-neutral-900 shadow-lg shadow-amber-500/20 hover:brightness-105" onclick="return prepareSubmit()">
                            Save quotation
                        </button>
                        <a href="{{ route('cctv-quotations.index') }}" class="rounded-xl border border-[var(--border)] px-5 py-3 text-[13px] font-semibold text-[var(--muted)] no-underline hover:text-[var(--text)]">Cancel</a>
                    </div>
                </div>

                <aside class="lg:sticky lg:top-24">
                    <div class="rounded-2xl border border-violet-500/30 bg-gradient-to-br from-violet-500/10 to-amber-600/5 p-5">
                        <div class="flex items-center gap-3 border-b border-violet-500/20 pb-4">
                            <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-gradient-to-br from-[#FFEE32] to-amber-600 text-lg text-neutral-900">🤖</div>
                            <div>
                                <div class="text-[14px] font-bold text-[var(--text)]">Live preview</div>
                                <div class="text-[11px] text-[var(--muted)]">Margin engine (same as save)</div>
                            </div>
                        </div>
                        <div class="mt-4 rounded-xl border border-violet-500/20 bg-violet-500/5 py-4 text-center">
                            <div class="text-[10px] font-bold uppercase tracking-wider text-[var(--muted)]">Estimated total</div>
                            <div class="mt-1 text-2xl font-extrabold text-violet-200">₹ <span id="sSelling">0.00</span></div>
                        </div>
                        <div class="mt-4 space-y-2 text-[13px]">
                            <div class="flex justify-between rounded-lg bg-[var(--surface2)]/80 px-3 py-2">
                                <span class="text-[var(--muted)]">Vendor cost</span>
                                <span class="font-semibold" id="sCost">₹0.00</span>
                            </div>
                            <div class="flex justify-between rounded-lg bg-[var(--surface2)]/80 px-3 py-2">
                                <span class="text-[var(--muted)]">Profit (₹)</span>
                                <span class="font-semibold" id="sTargetProfit">₹0.00</span>
                            </div>
                        </div>
                        <p id="previewMeta" class="mt-3 rounded-lg border border-violet-500/20 bg-violet-500/5 px-3 py-2 text-[11px] leading-relaxed text-violet-200/90"></p>
                        <p class="mt-4 text-[11px] leading-relaxed text-[var(--muted)]">Camera installation and configuration fees are added automatically when any line includes “camera”.</p>
                        <div class="mt-4 space-y-2 border-t border-violet-500/15 pt-4 text-[13px]">
                            <div class="flex justify-between rounded-lg bg-[var(--surface2)]/80 px-3 py-2">
                                <span class="text-[var(--muted)]">Advance</span>
                                <span class="font-semibold" id="sAdvance">₹0.00</span>
                            </div>
                            <div class="flex justify-between rounded-lg bg-[var(--surface2)]/80 px-3 py-2">
                                <span class="text-[var(--muted)]">Balance due</span>
                                <span class="font-semibold text-amber-200" id="sBalance">₹0.00</span>
                            </div>
                        </div>
                    </div>
                </aside>
            </form>

            <script>
            const PREVIEW_URL = @json(route('cctv-quotations.preview'));
            const MULTIPLIERS = {'camera':1.40,'cctv':1.40,'dvr':1.35,'nvr':1.35,'switch':1.30,'cable':1.25,'patch':1.25,'ups':1.30,'installation':1.10,'config':1.10,'labour':1.10,'service':1.10};
            const DEFAULT_MULT = 1.30;
            let previewTimer = null;

            function getMultiplier(name) {
              const n = (name || '').toLowerCase();
              for (const [kw, m] of Object.entries(MULTIPLIERS)) {
                if (n.includes(kw)) return m;
              }
              return DEFAULT_MULT;
            }

            function fmt(n) {
              return new Intl.NumberFormat('en-IN', {minimumFractionDigits:2, maximumFractionDigits:2}).format(n);
            }

            function cameraAddonTotal() {
              let cam = 0;
              document.querySelectorAll('.item-template').forEach(row => {
                const name = (row.querySelector('.item-name') || {}).value || '';
                const qty = parseFloat((row.querySelector('.item-qty') || {}).value) || 0;
                if (name.toLowerCase().includes('camera')) cam += qty;
              });
              if (cam <= 0) return 0;
              const install = cam * 250;
              const config = 800 + (cam * 250);
              return install + config;
            }

            /** Rough client-side fallback if preview API fails (category multipliers only). */
            function recalcLocalFallback(offline) {
              const targetPct = parseFloat(document.getElementById('targetProfit').value) || 20;
              let vendorTotal = 0;

              document.querySelectorAll('.item-template').forEach(row => {
                const name = (row.querySelector('.item-name') || {}).value || '';
                const qty = parseFloat((row.querySelector('.item-qty') || {}).value) || 0;
                const vendor = parseFloat((row.querySelector('.item-vendor') || {}).value) || 0;
                const lineVendor = qty * vendor;
                vendorTotal += lineVendor;
                const mult = getMultiplier(name);
                const estSell = vendor * mult;
                const headroom = vendor > 0 ? ((estSell - vendor) / vendor * 100).toFixed(0) + '%' : '—';
                const estEl = row.querySelector('[data-field="est"]');
                const hrEl = row.querySelector('[data-field="headroom"]');
                if (estEl) estEl.textContent = vendor > 0 ? '₹' + fmt(estSell) : '—';
                if (hrEl) hrEl.textContent = headroom;
              });

              const targetProfit = vendorTotal * (targetPct / 100);
              const addon = cameraAddonTotal();
              const estimatedTotal = vendorTotal + targetProfit + addon;
              const advance = parseFloat(document.getElementById('advanceInput').value) || 0;
              const balance = Math.max(0, estimatedTotal - advance);

              document.getElementById('sCost').textContent = '₹' + fmt(vendorTotal);
              document.getElementById('sSelling').textContent = fmt(estimatedTotal);
              document.getElementById('sTargetProfit').textContent = '₹' + fmt(targetProfit) + (addon > 0 ? ' + ' + fmt(addon) + ' svc' : '');
              document.getElementById('sAdvance').textContent = '₹' + fmt(advance);
              document.getElementById('sBalance').textContent = '₹' + fmt(balance);
              const meta = document.getElementById('previewMeta');
              if (meta) meta.textContent = offline ? 'Offline estimate — reconnect to use full margin engine.' : '';
            }

            function previewFromServer() {
              const rows = document.querySelectorAll('.item-template');
              const items = [];
              rows.forEach(row => {
                const name = (row.querySelector('.item-name') || {}).value || '';
                const qty = parseFloat((row.querySelector('.item-qty') || {}).value) || 0;
                const vendor = parseFloat((row.querySelector('.item-vendor') || {}).value) || 0;
                if (name.trim() && qty > 0 && vendor > 0) {
                  items.push({ name: name.trim(), qty, vendor_price: vendor });
                }
              });

              if (items.length === 0) {
                rows.forEach(row => {
                  const estEl = row.querySelector('[data-field="est"]');
                  const hrEl = row.querySelector('[data-field="headroom"]');
                  if (estEl) estEl.textContent = '—';
                  if (hrEl) hrEl.textContent = '—';
                });
                const advance = parseFloat(document.getElementById('advanceInput').value) || 0;
                document.getElementById('sCost').textContent = '₹0.00';
                document.getElementById('sSelling').textContent = fmt(0);
                document.getElementById('sTargetProfit').textContent = '₹0.00';
                document.getElementById('sAdvance').textContent = '₹' + fmt(advance);
                document.getElementById('sBalance').textContent = '₹0.00';
                const meta = document.getElementById('previewMeta');
                if (meta) meta.textContent = '';
                return;
              }

              const targetPct = parseFloat(document.getElementById('targetProfit').value) || 20;
              const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

              fetch(PREVIEW_URL, {
                method: 'POST',
                headers: {
                  'Content-Type': 'application/json',
                  'Accept': 'application/json',
                  'X-CSRF-TOKEN': token,
                  'X-Requested-With': 'XMLHttpRequest',
                },
                body: JSON.stringify({ target_profit: targetPct, items }),
              })
                .then(r => r.json())
                .then(data => {
                  if (data.success === false) {
                    recalcLocalFallback(true);
                    const m = document.getElementById('previewMeta');
                    if (m && data.message) m.textContent = data.message;
                    return;
                  }
                  const d = data.success ? (data.data || {}) : data;
                  if (!d.lines) {
                    recalcLocalFallback(true);
                    return;
                  }
                  let li = 0;
                  rows.forEach(row => {
                    const name = (row.querySelector('.item-name') || {}).value || '';
                    const qty = parseFloat((row.querySelector('.item-qty') || {}).value) || 0;
                    const vendor = parseFloat((row.querySelector('.item-vendor') || {}).value) || 0;
                    const estEl = row.querySelector('[data-field="est"]');
                    const hrEl = row.querySelector('[data-field="headroom"]');
                    if (!name.trim() || qty <= 0 || vendor <= 0) {
                      if (estEl) estEl.textContent = '—';
                      if (hrEl) hrEl.textContent = '—';
                      return;
                    }
                    const line = d.lines[li++];
                    if (line && estEl) estEl.textContent = '₹' + fmt(line.selling_price);
                    if (line && hrEl) hrEl.textContent = (line.margin_pct != null ? Number(line.margin_pct).toFixed(0) : '0') + '%';
                  });

                  const advance = parseFloat(document.getElementById('advanceInput').value) || 0;
                  const balance = Math.max(0, d.final_total - advance);
                  document.getElementById('sCost').textContent = '₹' + fmt(d.vendor_total);
                  document.getElementById('sSelling').textContent = fmt(d.final_total);
                  document.getElementById('sTargetProfit').textContent = '₹' + fmt(d.profit_amount);
                  document.getElementById('sAdvance').textContent = '₹' + fmt(advance);
                  document.getElementById('sBalance').textContent = '₹' + fmt(balance);

                  const meta = document.getElementById('previewMeta');
                  if (meta) {
                    let t = 'Overall margin ' + Number(d.margin_pct).toFixed(1) + '% on vendor cost';
                    if (d.iterations) t += ' · Solver ' + d.iterations + ' pass' + (d.iterations === 1 ? '' : 'es');
                    if (d.addon) t += ' · Camera add-on ₹' + fmt(d.addon.install + d.addon.config);
                    meta.textContent = t;
                  }
                })
                .catch(() => recalcLocalFallback(true));
            }

            function recalc() {
              clearTimeout(previewTimer);
              previewTimer = setTimeout(previewFromServer, 320);
            }

            function addRow() {
              const tpl = document.querySelector('.item-template').cloneNode(true);
              tpl.classList.add('item-template');
              tpl.querySelectorAll('input').forEach(i => { i.value = i.name && i.name.includes('qty') ? '1' : ''; });
              tpl.querySelectorAll('[data-field]').forEach(el => { el.textContent = '—'; });
              document.getElementById('itemsContainer').appendChild(tpl);
              recalc();
            }

            function removeRow(btn) {
              const rows = document.querySelectorAll('.item-template');
              if (rows.length <= 1) return;
              btn.closest('.item-row').remove();
              recalc();
            }

            function prepareSubmit() {
              const custId = document.getElementById('csHidden').value;
              if (!custId || custId === '0') { alert('Please select a customer.'); return false; }
              let hasValid = false;
              document.querySelectorAll('.item-template').forEach(row => {
                const name = (row.querySelector('.item-name') || {}).value || '';
                const vendor = parseFloat((row.querySelector('.item-vendor') || {}).value) || 0;
                if (name.trim() && vendor > 0) hasValid = true;
              });
              if (!hasValid) { alert('Add at least one item with name and vendor price.'); return false; }
              return true;
            }

            let acTimer;
            document.addEventListener('input', function(e) {
              if (!e.target.matches('.item-name')) return;
              const el = e.target;
              clearTimeout(acTimer);
              const q = el.value.trim();
              if (q.length < 1) return;
              acTimer = setTimeout(() => {
                fetch('{{ route('cctv-quotations.items-autocomplete') }}?q=' + encodeURIComponent(q))
                  .then(r => r.json())
                  .then(data => {
                    const arr = (data && data.success === true && Array.isArray(data.data)) ? data.data : (Array.isArray(data) ? data : []);
                    const old = el.parentElement.querySelector('.item-ac-list');
                    if (old) old.remove();
                    if (!Array.isArray(arr) || arr.length === 0) return;
                    const ul = document.createElement('ul');
                    ul.className = 'item-ac-list';
                    ul.style.cssText = 'position:absolute;top:100%;left:0;right:0;background:var(--surface2);border:1px solid var(--border);border-radius:8px;max-height:120px;overflow-y:auto;z-index:999;list-style:none;margin:2px 0 0;padding:0;';
                    arr.slice(0, 6).forEach(val => {
                      const li = document.createElement('li');
                      li.textContent = val;
                      li.style.cssText = 'padding:6px 10px;cursor:pointer;font-size:12px;';
                      li.onclick = () => { el.value = val; ul.remove(); recalc(); };
                      ul.appendChild(li);
                    });
                    el.parentElement.style.position = 'relative';
                    el.parentElement.appendChild(ul);
                    setTimeout(() => ul.remove(), 8000);
                  });
              }, 300);
            });

            const csInput = document.getElementById('csInput');
            const csResults = document.getElementById('csResults');
            const csSelected = document.getElementById('csSelected');
            const csName = document.getElementById('csName');
            if (csInput && csResults) {
              let searchTimer;
              csInput.addEventListener('input', function() {
                clearTimeout(searchTimer);
                const q = this.value.trim();
                if (q.length < 2) { csResults.style.display = 'none'; return; }
                searchTimer = setTimeout(() => {
                  fetch('{{ route('customers.search') }}?q=' + encodeURIComponent(q))
                    .then(r => r.json())
                    .then(data => {
                      const rows = (data && data.success === true && Array.isArray(data.data)) ? data.data : (Array.isArray(data) ? data : []);
                      csResults.innerHTML = '';
                      if (!rows.length) { csResults.style.display = 'none'; return; }
                      rows.forEach(c => {
                        const d = document.createElement('div');
                        d.className = 'cursor-pointer border-b border-[var(--border)] px-3 py-2 text-[13px] last:border-0 hover:bg-[var(--surface)]';
                        d.innerHTML = '<strong>' + c.name + '</strong><div class="text-[11px] text-[var(--muted)]">' + (c.subtext || c.mobile || '') + '</div>';
                        d.onclick = () => {
                          document.getElementById('csHidden').value = c.id;
                          if (csName) csName.textContent = c.name;
                          if (csSelected) csSelected.classList.remove('hidden');
                          if (csInput) csInput.classList.add('hidden');
                          csResults.style.display = 'none';
                        };
                        csResults.appendChild(d);
                      });
                      csResults.style.display = 'block';
                    });
                }, 300);
              });
            }
            function clearCustomer() {
              const h = document.getElementById('csHidden');
              if (h) h.value = '';
              if (csName) csName.textContent = '';
              if (csSelected) csSelected.classList.add('hidden');
              if (csInput) { csInput.classList.remove('hidden'); csInput.value = ''; }
            }
            document.addEventListener('click', e => {
              if (csResults && !csResults.contains(e.target) && e.target !== csInput) csResults.style.display = 'none';
            });

            recalc();
            </script>
        @endif
    </div>
@endsection
