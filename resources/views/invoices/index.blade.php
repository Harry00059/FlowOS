@extends('layouts.shell-invoice', [
    'mobileNavActive' => $mobileNavActive ?? 'invoices',
])

@section('title', 'Invoices — SST Ventures OS')

@section('content')
    @if (! $hasTable)
        <x-page>
            <x-card>
                <p class="text-[13px] text-amber-100" role="status">
                    The <code class="rounded bg-black/20 px-1.5 py-0.5 text-[12px]">invoices</code> table is missing. Import your legacy schema or run migrations.
                </p>
            </x-card>
        </x-page>
    @else
        <div
            class="inv-list-page inv-shell-body"
            id="inv-list-root"
            data-inv-total="{{ $invoices->total() }}"
            data-inv-per-page="{{ $invoices->perPage() }}"
            data-inv-filters="{{ e($filterJson) }}"
        >
            <header class="inv-shell-topbar inv-reveal" aria-label="Invoices">
                <a href="{{ $breadcrumbRootUrl ?? route('admin.dashboard') }}" class="inv-topbar-back" title="Back" aria-label="Back to {{ $breadcrumbRootLabel ?? 'dashboard' }}">←</a>
                <div class="inv-shell-topbar-text">
                    <div class="inv-shell-topbar-title">Invoices</div>
                    <div class="inv-shell-topbar-sub">{{ $invoices->total() }} invoice{{ $invoices->total() !== 1 ? 's' : '' }}</div>
                </div>
                <div class="inv-shell-topbar-right">
                    @if ($ui['show_quick_bill'])
                        <a
                            href="{{ route('invoices.quick-bill') }}"
                            class="inv-shell-topbar-btn inv-shell-topbar-btn--outline"
                        >
                            ⚡ Quick bill
                        </a>
                    @endif
                    @if ($ui['show_new_invoice_button'])
                        <a href="{{ route('invoices.create') }}" class="inv-shell-topbar-btn inv-shell-topbar-btn--primary">
                            + New invoice
                        </a>
                    @endif
                </div>
            </header>

            @if ($flashOk)
                <div class="inv-flash-ok inv-reveal" role="status">✓ {{ $flashOk }}</div>
            @endif

            @if (session('success'))
                <div class="inv-flash-ok inv-reveal" role="status">✓ {{ session('success') }}</div>
            @endif

            @if (session('error'))
                <div class="inv-flash-err inv-reveal" role="alert">{{ session('error') }}</div>
            @endif

            @if ($filterInvoiceId > 0)
                <div class="inv-flash-warn inv-reveal" role="status">
                    <strong>Single-invoice view:</strong> the address bar has
                    <code class="rounded bg-[var(--surface2)] px-1.5 py-0.5 text-[12px]">?id={{ $filterInvoiceId }}</code>, so only that invoice is listed.
                    <a href="{{ $filterUrls['index'] }}" class="inv-flash-link">View all invoices</a>
                </div>
            @endif

            <section class="inv-list-summary inv-reveal" aria-label="Summary">
                <div class="inv-stat-grid">
                    <div class="inv-stat-card inv-stat-card--s1">
                        <div class="inv-stat-num">{{ $summaryMoney['total_billed'] }}</div>
                        <div class="inv-stat-lbl">Total billed</div>
                        @if ($trendPct !== null)
                            <div class="inv-stat-meta {{ $trendMetaClass }}">
                                {{ $trendPctSigned }}% vs last month
                            </div>
                        @endif
                    </div>
                    <div class="inv-stat-card inv-stat-card--s2">
                        <div class="inv-stat-num">{{ $summaryMoney['total_collected'] }}</div>
                        <div class="inv-stat-lbl">Collected</div>
                        <div class="inv-stat-rate-bar" aria-hidden="true">
                            <div class="inv-stat-rate-bar-fill" style="width: {{ min(100, (int) $collectionPct) }}%"></div>
                        </div>
                        <div class="inv-stat-meta">{{ $collectionPct }}% collection rate</div>
                    </div>
                    <div class="inv-stat-card inv-stat-card--s3">
                        <div class="inv-stat-num" style="color:var(--red,#f87171)">{{ $summaryMoney['total_balance'] }}</div>
                        <div class="inv-stat-lbl">Outstanding</div>
                    </div>
                    <div class="inv-stat-card inv-stat-card--s4">
                        <div class="inv-stat-num" style="color:var(--red,#f87171)">{{ $summaryMoney['overdue'] }}</div>
                        <div class="inv-stat-lbl">Overdue &gt;30d</div>
                    </div>
                    <div class="inv-stat-card inv-stat-card--s5">
                        <div class="inv-stat-num" style="color:#c4b5fd">{{ $summaryMoney['month_revenue'] }}</div>
                        <div class="inv-stat-lbl">This month</div>
                    </div>
                    <div class="inv-stat-card inv-stat-card--s6">
                        <div class="inv-stat-num" style="color:var(--amber,#fbbf24)">{{ (int) ($stats->pending ?? 0) }}</div>
                        <div class="inv-stat-lbl">Pending</div>
                    </div>
                </div>
            </section>

            <section class="inv-filter-panel inv-reveal" aria-label="Filters">
                <form method="get" action="{{ route('invoices.index') }}" id="inv-filter-form">
                    @if ($filterInvoiceId > 0)
                        <input type="hidden" name="id" value="{{ $filterInvoiceId }}">
                    @endif
                    @if ($filters['filter_job_id'] > 0)
                        <input type="hidden" name="job_id" value="{{ $filters['filter_job_id'] }}">
                    @endif
                    @if ($filters['filter_customer_id'] > 0)
                        <input type="hidden" name="customer_id" value="{{ $filters['filter_customer_id'] }}">
                    @endif

                    <div class="inv-filter-row-search">
                        <div class="inv-search-wrap">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="16" height="16" aria-hidden="true">
                                <circle cx="11" cy="11" r="8" />
                                <path d="M21 21l-4.35-4.35" />
                            </svg>
                            <input
                                type="search"
                                name="q"
                                id="inv-q"
                                value="{{ $filters['search'] }}"
                                placeholder="Invoice no, job no (e.g. CP-013), customer, mobile… (Ctrl+K)"
                                autocomplete="off"
                                aria-label="Search invoices"
                            />
                        </div>
                        <button type="submit" class="inv-filter-apply-btn">Apply</button>
                    </div>

                    <div class="inv-filter-row-chips">
                        <a href="{{ $filterUrls['chip_all'] }}" class="inv-chip {{ $filters['pstatus'] === '' && ! $filters['overdue'] ? 'inv-chip--active' : '' }}">All</a>
                        <a href="{{ $filterUrls['chip_pending'] }}" class="inv-chip inv-chip--pending {{ $filters['pstatus'] === 'pending' ? 'inv-chip--active' : '' }}">Pending</a>
                        <a href="{{ $filterUrls['chip_partial'] }}" class="inv-chip inv-chip--partial {{ $filters['pstatus'] === 'partial' ? 'inv-chip--active' : '' }}">Partial</a>
                        <a href="{{ $filterUrls['chip_paid'] }}" class="inv-chip inv-chip--paid {{ $filters['pstatus'] === 'paid' ? 'inv-chip--active' : '' }}">Paid</a>
                        <a href="{{ $filterUrls['chip_overdue'] }}" class="inv-chip inv-chip--overdue {{ $filters['overdue'] ? 'inv-chip--active' : '' }}"><span class="inv-chip-status-dot" aria-hidden="true"></span>Overdue</a>

                        <select name="div" class="inv-filter-select inv-filter-select--div" onchange="this.form.submit()">
                            <option value="">All Divisions</option>
                            @foreach ($divCodes as $code)
                                <option value="{{ $code }}" @selected($filters['div_sel'] === $code)>{{ $code }}</option>
                            @endforeach
                        </select>

                        <select name="sort" class="inv-filter-select inv-filter-select--sort" onchange="this.form.submit()">
                            <option value="newest" @selected($sort === 'newest')>Newest first</option>
                            <option value="oldest" @selected($sort === 'oldest')>Oldest first</option>
                            <option value="amount" @selected($sort === 'amount')>Highest amount</option>
                            <option value="amount_asc" @selected($sort === 'amount_asc')>Lowest amount</option>
                            <option value="balance" @selected($sort === 'balance')>Highest balance</option>
                            <option value="balance_asc" @selected($sort === 'balance_asc')>Lowest balance</option>
                            <option value="customer_asc" @selected($sort === 'customer_asc')>Customer A–Z</option>
                            <option value="customer_desc" @selected($sort === 'customer_desc')>Customer Z–A</option>
                        </select>

                        @if ($filters['has_active_filters'])
                            <a href="{{ $filterUrls['index'] }}" class="inv-ra-btn inv-ra-btn--clear">✕ Clear all</a>
                        @endif
                    </div>

                    <div class="inv-date-bar">
                        <span class="inv-date-bar-label">Date</span>
                        <a href="{{ $filterUrls['date_today'] }}" class="inv-date-chip {{ $filters['date_preset'] === 'today' ? 'inv-date-chip--active' : '' }}">Today</a>
                        <a href="{{ $filterUrls['date_week'] }}" class="inv-date-chip {{ $filters['date_preset'] === 'week' ? 'inv-date-chip--active' : '' }}">This week</a>
                        <a href="{{ $filterUrls['date_month'] }}" class="inv-date-chip {{ $filters['date_preset'] === 'month' ? 'inv-date-chip--active' : '' }}">This month</a>
                        <span class="inv-date-bar-muted">or</span>
                        <input type="date" name="from" form="inv-filter-form" class="inv-date-input" value="{{ $filters['from'] }}" aria-label="From date" />
                        <span class="inv-date-bar-muted">–</span>
                        <input type="date" name="to" form="inv-filter-form" class="inv-date-input" value="{{ $filters['to'] }}" aria-label="To date" />
                        <button type="submit" form="inv-filter-form" class="inv-date-chip inv-date-chip--apply">Apply range</button>
                        @if ($filters['date_preset'] || $filters['from'] || $filters['to'])
                            <a href="{{ $filterUrls['date_clear'] }}" class="inv-date-chip inv-date-chip--danger">✕ Date</a>
                        @endif
                    </div>

                    <div class="inv-saved-views-wrap" aria-label="Saved views">
                        <span class="inv-saved-label">Saved views</span>
                        <button type="button" class="inv-save-view-btn" id="inv-save-view-btn" title="Save current filters">+ Save view</button>
                        <div class="inv-saved-chips" id="inv-saved-views-chips"></div>
                    </div>
                </form>
            </section>

            <div class="inv-sticky-context inv-reveal" id="inv-sticky-context" role="status">
                <span>Filtered <strong id="inv-sticky-count">{{ $listMeta['sticky_count_label'] }}</strong></span>
                <span aria-hidden="true">·</span>
                <span>Outstanding <strong>{{ $summaryMoney['total_balance'] }}</strong></span>
                <span aria-hidden="true">·</span>
                <span>Billed <strong>{{ $summaryMoney['total_billed'] }}</strong></span>
                <span aria-hidden="true">·</span>
                <span>Pending <strong>{{ (int) ($stats->pending ?? 0) }}</strong></span>
            </div>

            <section class="inv-table-section inv-reveal" aria-label="Invoice list">
                <div class="flowos-data-table inv-table-wrap">
                <div class="flowos-data-table__toolbar inv-table-toolbar inv-table-toolbar--stack">
                    <div class="inv-table-toolbar-extras">
                        <p class="inv-table-toolbar-summary">
                            @if ($filters['is_table_toolbar_filtered'])
                                Showing {{ $invoices->total() }} result{{ $invoices->total() !== 1 ? 's' : '' }}
                            @else
                                All {{ $invoices->total() }} invoice{{ $invoices->total() !== 1 ? 's' : '' }}
                            @endif
                            @if ($listMeta['show_select_all_matching'])
                                <span class="inv-toolbar-sep" aria-hidden="true">—</span>
                                <button type="button" class="inv-select-all-matching" id="inv-select-all-matching">
                                    Select all {{ $invoices->total() }} matching
                                </button>
                            @endif
                        </p>
                        <div class="inv-density-toggle" role="group" aria-label="Table density">
                            <button type="button" id="inv-density-comfortable" aria-pressed="true" data-inv-density="comfortable">Comfortable</button>
                            <button type="button" id="inv-density-compact" aria-pressed="false" data-inv-density="compact">Compact</button>
                        </div>
                    </div>
                    <div class="inv-table-toolbar-row2">
                        <div class="inv-per-page">
                            <span>Show:</span>
                            <select name="per" form="inv-filter-form" class="inv-filter-select inv-filter-select--per" onchange="document.getElementById('inv-filter-form').submit()">
                                @foreach ([25, 50, 100] as $pp)
                                    <option value="{{ $pp }}" @selected($perPage === $pp)>{{ $pp }}</option>
                                @endforeach
                            </select>
                        </div>
                        <a href="{{ $exportCsvUrl }}" class="inv-ra-btn inv-ra-btn--toolbar">↓ CSV</a>
                        <a href="{{ $exportExcelUrl }}" class="inv-ra-btn inv-ra-btn--toolbar">↓ Excel</a>
                    </div>
                </div>

                <div class="flowos-data-table__scroll inv-table-scroll">
                    <table class="inv-table">
                        <thead>
                            <tr>
                                <th class="inv-th-check" scope="col">
                                    <input type="checkbox" id="inv-select-all" title="Select all on this page" class="inv-row-check inv-row-check--header" />
                                </th>
                                <th class="inv-th-caps">Invoice no</th>
                                <th class="inv-th-sort inv-th-caps {{ $sortTh['customer'] }}" data-inv-sort="customer" scope="col">
                                    Customer <span class="inv-sort-arrow"></span>
                                </th>
                                <th class="inv-th-caps">Job</th>
                                <th class="inv-th-caps">Div</th>
                                <th class="inv-th-sort inv-th-caps {{ $sortTh['amount'] }}" data-inv-sort="amount" scope="col">
                                    Amount <span class="inv-sort-arrow"></span>
                                </th>
                                <th class="inv-th-caps">Paid</th>
                                <th class="inv-th-sort inv-th-caps {{ $sortTh['balance'] }}" data-inv-sort="balance" scope="col">
                                    Balance <span class="inv-sort-arrow"></span>
                                </th>
                                <th class="inv-th-caps">Status</th>
                                <th class="inv-th-sort inv-th-caps {{ $sortTh['date'] }}" data-inv-sort="date" scope="col">
                                    Date <span class="inv-sort-arrow"></span>
                                </th>
                                <th class="inv-th-caps inv-th-actions">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($invoices as $row)
                                <tr
                                    class="{{ $row['row_class'] }}"
                                    data-inv-href="{{ $row['show_url'] }}"
                                    data-inv-wa="{{ $row['wa_url'] ?? '' }}"
                                >
                                    <td class="inv-td-check" data-inv-stop="1">
                                        <input type="checkbox" class="inv-row-check" value="{{ $row['id'] }}" />
                                    </td>
                                    <td>
                                        <a href="{{ $row['show_url'] }}" class="inv-num inv-num--link inv-legacy-gold" data-inv-stop="1">{{ $row['invoice_number_display'] }}</a>
                                    </td>
                                    <td data-inv-stop="1">
                                        @if ($row['customer_id'] > 0)
                                            <a href="{{ $row['customer_crm_url'] }}" class="inv-table-link inv-legacy-gold">{{ $row['customer_name'] }}</a>
                                        @else
                                            <span class="inv-table-strong inv-legacy-gold">{{ $row['customer_name'] }}</span>
                                        @endif
                                        @if ($row['mobile'] !== '')
                                            <div class="inv-table-muted">{{ $row['mobile'] }}</div>
                                        @endif
                                    </td>
                                    <td class="inv-td-job" data-inv-stop="1">
                                        @if ($row['job_id'] > 0)
                                            <a href="{{ $row['job_href'] }}" class="inv-table-link inv-legacy-gold">{{ $row['job_number_display'] }}</a>
                                        @else
                                            <span class="inv-td-empty" title="No job linked">—</span>
                                        @endif
                                    </td>
                                    <td>
                                        <span
                                            class="inv-badge"
                                            style="background:{{ $row['div_badge']['bg'] }};color:{{ $row['div_badge']['fg'] }};border:1px solid {{ $row['div_badge']['bd'] }}"
                                        >{{ $row['div_code'] }}</span>
                                    </td>
                                    <td class="inv-td-num">{{ $row['final_total_money'] }}</td>
                                    <td class="inv-td-paid">
                                        <span class="inv-paid-amount-line">
                                            {{ $row['amount_paid_money'] }}
                                            @if ($row['row_paid'])
                                                <span class="inv-paid-inline-check" aria-hidden="true">✓</span>
                                            @endif
                                        </span>
                                        <div class="inv-pay-bar"><div class="inv-pay-bar-fill" style="width:{{ $row['paid_percent'] }}%"></div></div>
                                    </td>
                                    <td class="inv-td-balance {{ $row['balance_td_class'] }}">
                                        @if ($row['balance_is_due'])
                                            {{ $row['balance_money'] }}
                                        @else
                                            ✓
                                        @endif
                                    </td>
                                    <td>
                                        <span class="inv-badge {{ $row['payment_status_tone'] }}">{{ $row['payment_status_label'] }}</span>
                                        @if ($row['aging_dot'] === 'red')
                                            <span class="inv-aging-dot inv-aging-dot--red" title="{{ $row['days_old'] }} days old"></span>
                                        @elseif ($row['aging_dot'] === 'orange')
                                            <span class="inv-aging-dot inv-aging-dot--orange" title="{{ $row['days_old'] }} days old"></span>
                                        @endif
                                    </td>
                                    <td class="inv-td-date">
                                        @if ($row['has_created_at'])
                                            {{ $row['date_label'] }}
                                            <div class="inv-date-age">{{ $row['date_age_label'] }}</div>
                                        @else
                                            —
                                        @endif
                                    </td>
                                    <td class="inv-td-actions" data-inv-stop="1">
                                        <div class="inv-row-actions inv-row-actions--legacy">
                                            <a
                                                href="{{ $row['pdf_url'] }}"
                                                target="_blank"
                                                rel="noopener noreferrer"
                                                class="inv-ra-btn inv-ra-btn--print"
                                                data-inv-stop="1"
                                            >Print</a>
                                            @if ($row['wa_url'])
                                                <a
                                                    href="{{ $row['wa_url'] }}"
                                                    target="_blank"
                                                    rel="noopener noreferrer"
                                                    class="inv-ra-btn inv-ra-btn--wa"
                                                    data-inv-stop="1"
                                                >WhatsApp</a>
                                            @else
                                                <span class="inv-ra-btn inv-ra-btn--disabled" title="No mobile number on file">WhatsApp</span>
                                            @endif
                                            @if ($row['can_pay'])
                                                <button
                                                    type="button"
                                                    class="inv-ra-btn inv-ra-btn--pay inv-open-pay"
                                                    data-inv-id="{{ $row['id'] }}"
                                                    data-inv-num="{{ $row['invoice_number'] }}"
                                                    data-inv-bal="{{ $row['balance'] }}"
                                                    data-inv-stop="1"
                                                >Update payment</button>
                                            @else
                                                <span class="inv-ra-btn inv-ra-btn--disabled" title="No balance due">Paid</span>
                                            @endif
                                            @if ($row['can_edit'] || $row['can_delete'])
                                                <button
                                                    type="button"
                                                    class="inv-row-more-btn"
                                                    popovertarget="{{ $row['popover_id'] }}"
                                                    aria-label="More actions"
                                                    data-inv-stop="1"
                                                >
                                                    ⋯
                                                </button>
                                                <div id="{{ $row['popover_id'] }}" popover class="inv-row-popover">
                                                    @if ($row['can_edit'])
                                                        <a href="{{ $row['edit_url'] }}">Edit invoice</a>
                                                    @endif
                                                    @if ($row['can_delete'])
                                                        <form method="post" action="{{ $row['soft_delete_url'] }}" class="inv-popover-form" onsubmit="return confirm('Delete this invoice? It will be hidden from the list (soft-delete).');">
                                                            @csrf
                                                            <button type="submit" class="inv-popover-danger">Delete</button>
                                                        </form>
                                                    @endif
                                                </div>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="11" class="p-0">
                                        <div class="inv-empty-panel">
                                            <div class="text-4xl opacity-30" aria-hidden="true">🧾</div>
                                            @if ($filters['has_active_filters'])
                                                <p class="inv-empty-title">No invoices match these filters</p>
                                                <p class="inv-empty-hint">Try widening the date range, clearing the search box, or switching payment status.</p>
                                                <div class="inv-empty-actions">
                                                    <a href="{{ $filterUrls['empty_clear_dates'] }}" class="inv-chip">Clear dates</a>
                                                    <a href="{{ $filterUrls['empty_pending_only'] }}" class="inv-chip">Show pending only</a>
                                                    <a href="{{ $filterUrls['index'] }}" class="inv-chip inv-chip--ghost">Reset all filters</a>
                                                </div>
                                            @else
                                                <p class="inv-empty-sub">No invoices yet.</p>
                                                @if ($ui['show_empty_create_cta'])
                                                    <div class="inv-empty-actions">
                                                        <a href="{{ route('invoices.create') }}" class="inv-shell-topbar-btn inv-shell-topbar-btn--primary inv-empty-cta">+ Create first invoice</a>
                                                    </div>
                                                @endif
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                @if ($invoices->hasPages())
                    <div class="flowos-data-table__footer inv-list-pagination">
                        <div class="flowos-pagination-wrap">{{ $invoices->links() }}</div>
                    </div>
                @endif
                </div>
            </section>

            @if ($ui['show_fab'])
                <a href="{{ route('invoices.create') }}" class="inv-fab" title="New invoice (Ctrl+N)" aria-label="New invoice">+</a>
            @endif

            <dialog class="inv-pay-modal" id="inv-pay-modal" aria-labelledby="inv-pay-modal-title">
                <div id="inv-pay-modal-title" class="inv-pay-modal-title">💳 Record payment — <span id="inv-pay-num" class="inv-pay-modal-inv"></span></div>
                <form id="inv-pay-form">
                    <input type="hidden" name="invoice_id" id="inv-pay-id" />
                    <div class="inv-pay-row">
                        <div class="inv-pay-field">
                            <label for="inv-pay-amt">Amount (₹)</label>
                            <input type="number" name="amount" id="inv-pay-amt" min="0.01" step="0.01" required placeholder="0.00" />
                        </div>
                        <div class="inv-pay-field">
                            <label for="inv-pay-mode">Payment mode</label>
                            <select name="payment_mode" id="inv-pay-mode">
                                <option value="cash">Cash</option>
                                <option value="gpay">GPay</option>
                                <option value="gpay_sir">GPay (Sir)</option>
                                <option value="neft">NEFT</option>
                                <option value="credit">Credit</option>
                                <option value="n_a">N/A</option>
                            </select>
                        </div>
                    </div>
                    <div class="inv-pay-row">
                        <div class="inv-pay-field">
                            <label for="inv-pay-type">Type</label>
                            <select name="payment_type" id="inv-pay-type">
                                <option value="partial">Partial</option>
                                <option value="full">Full</option>
                                <option value="advance">Advance</option>
                            </select>
                        </div>
                        <div class="inv-pay-field">
                            <label for="inv-pay-notes">Reference / notes</label>
                            <input type="text" name="notes" id="inv-pay-notes" placeholder="Optional" />
                        </div>
                    </div>
                    <div class="inv-pay-actions">
                        <button type="button" class="inv-ra-btn inv-ra-btn--modal-secondary" id="inv-pay-cancel">Cancel</button>
                        <button type="submit" class="inv-ra-btn inv-ra-btn--modal-primary" id="inv-pay-submit">Save payment</button>
                    </div>
                </form>
            </dialog>

            <dialog class="inv-keys-dialog" id="inv-keys-dialog" aria-labelledby="inv-keys-title">
                <div class="inv-keys-dialog-inner">
                    <h2 id="inv-keys-title">Keyboard shortcuts</h2>
                    <table class="inv-keys-table">
                        <tbody>
                            <tr><td>Ctrl / ⌘ K</td><td>Focus search</td></tr>
                            <tr><td>/</td><td>Focus search</td></tr>
                            <tr><td>Ctrl / ⌘ N</td><td>New invoice (when available)</td></tr>
                            <tr><td>J / K</td><td>Move focus between rows</td></tr>
                            <tr><td>Enter</td><td>Open focused invoice</td></tr>
                            <tr><td>?</td><td>Show this panel</td></tr>
                        </tbody>
                    </table>
                    <button type="button" class="inv-keys-dialog-close" id="inv-keys-close">Close</button>
                </div>
            </dialog>

            <div class="inv-bulk-bar" id="inv-bulk-bar" aria-live="polite">
                <span class="inv-bulk-count" id="inv-bulk-count">0 selected</span>
                @if ($ui['show_bulk_mark_paid'])
                    <button type="button" class="inv-ra-btn inv-ra-btn--bulk-paid" id="inv-bulk-paid">✓ Mark paid</button>
                @endif
                <button type="button" class="inv-ra-btn inv-ra-btn--bulk" id="inv-bulk-remind">📲 Remind</button>
                <button type="button" class="inv-ra-btn inv-ra-btn--bulk" id="inv-bulk-csv">↓ Export CSV</button>
                <button type="button" class="inv-ra-btn inv-ra-btn--bulk" id="inv-bulk-clear" title="Clear selection">✕</button>
            </div>
        </div>

        @push('scripts')
            <script>
                (function () {
                    const root = document.getElementById('inv-list-root');
                    if (!root) return;

                    const payUrl = @json(route('invoices.payment-actions'));
                    const exportUrl = @json(route('invoices.export', ['format' => 'csv']));
                    const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
                    const LS_DENSITY = 'flowos.invoiceListDensity';
                    const LS_VIEWS = 'flowos.invoiceSavedViews';

                    let invBulkAllMatching = false;
                    let invBulkTotal = parseInt(root.dataset.invTotal || '0', 10);
                    let kbdRow = -1;

                    function jsonHeaders() {
                        return {
                            'Content-Type': 'application/json',
                            Accept: 'application/json',
                            'X-CSRF-TOKEN': csrf,
                            'X-Requested-With': 'XMLHttpRequest',
                        };
                    }

                    function getFilters() {
                        try {
                            return JSON.parse(root.dataset.invFilters || '{}');
                        } catch (e) {
                            return {};
                        }
                    }

                    function dataRows() {
                        return [...document.querySelectorAll('tbody tr[data-inv-href]')];
                    }

                    function setKbdFocus(i) {
                        const rows = dataRows();
                        rows.forEach((r) => r.classList.remove('inv-row--kbd-focus'));
                        if (i >= 0 && i < rows.length) {
                            kbdRow = i;
                            rows[i].classList.add('inv-row--kbd-focus');
                            rows[i].scrollIntoView({ block: 'nearest', behavior: 'smooth' });
                        } else {
                            kbdRow = -1;
                        }
                    }

                    function isTypingContext(el) {
                        return (
                            el &&
                            (el.closest('input, textarea, select, [contenteditable], dialog') ||
                                el.closest('.inv-row-popover'))
                        );
                    }

                    function applyDensity(mode) {
                        root.classList.toggle('inv-list-page--compact', mode === 'compact');
                        try {
                            localStorage.setItem(LS_DENSITY, mode);
                        } catch (e) {}
                        const c = document.getElementById('inv-density-comfortable');
                        const p = document.getElementById('inv-density-compact');
                        if (c) c.setAttribute('aria-pressed', mode === 'comfortable' ? 'true' : 'false');
                        if (p) p.setAttribute('aria-pressed', mode === 'compact' ? 'true' : 'false');
                    }
                    try {
                        const d = localStorage.getItem(LS_DENSITY);
                        if (d === 'compact') applyDensity('compact');
                    } catch (e) {}

                    document.getElementById('inv-density-comfortable')?.addEventListener('click', () => applyDensity('comfortable'));
                    document.getElementById('inv-density-compact')?.addEventListener('click', () => applyDensity('compact'));

                    function loadViews() {
                        try {
                            return JSON.parse(localStorage.getItem(LS_VIEWS) || '[]');
                        } catch (e) {
                            return [];
                        }
                    }
                    function saveViews(views) {
                        try {
                            localStorage.setItem(LS_VIEWS, JSON.stringify(views));
                        } catch (e) {}
                    }
                    function renderSavedChips() {
                        const el = document.getElementById('inv-saved-views-chips');
                        if (!el) return;
                        el.innerHTML = '';
                        loadViews().forEach((v, i) => {
                            const wrap = document.createElement('span');
                            wrap.className = 'inv-view-chip';
                            const a = document.createElement('a');
                            a.href = v.url;
                            a.textContent = v.name;
                            const rm = document.createElement('button');
                            rm.type = 'button';
                            rm.className = 'inv-view-chip-remove';
                            rm.setAttribute('aria-label', 'Remove saved view');
                            rm.textContent = '×';
                            rm.addEventListener('click', (e) => {
                                e.preventDefault();
                                e.stopPropagation();
                                const views = loadViews().filter((_, j) => j !== i);
                                saveViews(views);
                                renderSavedChips();
                            });
                            wrap.appendChild(a);
                            wrap.appendChild(rm);
                            el.appendChild(wrap);
                        });
                    }
                    document.getElementById('inv-save-view-btn')?.addEventListener('click', () => {
                        const name = window.prompt('Name this view (e.g. CP overdue)');
                        if (!name || !String(name).trim()) return;
                        const views = loadViews();
                        views.push({ name: String(name).trim(), url: window.location.pathname + window.location.search });
                        saveViews(views);
                        renderSavedChips();
                    });
                    renderSavedChips();

                    document.querySelectorAll('tr[data-inv-href]').forEach((row) => {
                        row.addEventListener('click', (e) => {
                            if (window.getSelection()?.toString()) return;
                            if (e.target.closest('[data-inv-stop], a, button, input, label, select, [popover]')) return;
                            const href = row.getAttribute('data-inv-href');
                            if (href) window.location.href = href;
                        });
                    });

                    document.querySelectorAll('th.inv-th-sort').forEach((th) => {
                        th.addEventListener('click', () => {
                            const params = new URLSearchParams(window.location.search);
                            const cur = params.get('sort') || 'newest';
                            const key = th.getAttribute('data-inv-sort');
                            const map = {
                                date: { asc: 'newest', desc: 'oldest' },
                                amount: { asc: 'amount', desc: 'amount_asc' },
                                balance: { asc: 'balance', desc: 'balance_asc' },
                                customer: { asc: 'customer_asc', desc: 'customer_desc' },
                            };
                            const opts = map[key];
                            if (!opts) return;
                            const next = cur === opts.asc ? opts.desc : opts.asc;
                            params.set('sort', next);
                            params.set('page', '1');
                            window.location.search = params.toString();
                        });
                    });

                    const selectAll = document.getElementById('inv-select-all');
                    const bulkBar = document.getElementById('inv-bulk-bar');
                    const bulkCount = document.getElementById('inv-bulk-count');
                    const checks = () => [...document.querySelectorAll('.inv-row-check')];

                    function updateBulk() {
                        if (invBulkAllMatching) {
                            if (bulkCount) bulkCount.textContent = 'All ' + invBulkTotal + ' matching (filtered)';
                            bulkBar?.classList.add('inv-bulk-bar--visible');
                            if (selectAll) {
                                selectAll.checked = false;
                                selectAll.indeterminate = true;
                            }
                            return;
                        }
                        const c = checks().filter((x) => x.checked);
                        if (bulkCount) bulkCount.textContent = c.length + ' selected';
                        bulkBar?.classList.toggle('inv-bulk-bar--visible', c.length > 0);
                        if (selectAll) selectAll.indeterminate = c.length > 0 && c.length < checks().length;
                    }

                    selectAll?.addEventListener('change', () => {
                        invBulkAllMatching = false;
                        checks().forEach((x) => {
                            x.checked = selectAll.checked;
                        });
                        updateBulk();
                    });
                    checks().forEach((c) =>
                        c.addEventListener('change', () => {
                            invBulkAllMatching = false;
                            updateBulk();
                        }),
                    );

                    document.getElementById('inv-select-all-matching')?.addEventListener('click', () => {
                        invBulkAllMatching = true;
                        invBulkTotal = parseInt(root.dataset.invTotal || '0', 10);
                        checks().forEach((c) => {
                            c.checked = false;
                        });
                        if (selectAll) {
                            selectAll.checked = false;
                            selectAll.indeterminate = false;
                        }
                        updateBulk();
                    });

                    document.getElementById('inv-bulk-paid')?.addEventListener('click', () => {
                        const btn = document.getElementById('inv-bulk-paid');
                        let payload;
                        if (invBulkAllMatching) {
                            if (!confirm('Mark ALL ' + invBulkTotal + ' filtered invoice(s) as fully paid? Max 500 per operation. This cannot be undone.')) return;
                            payload = { action: 'bulk_mark_paid', all_matching: true, filters: getFilters() };
                        } else {
                            const ids = checks()
                                .filter((c) => c.checked)
                                .map((c) => c.value);
                            if (!ids.length) return;
                            if (!confirm('Mark ' + ids.length + ' invoice(s) as fully paid? This cannot be undone.')) return;
                            payload = { action: 'bulk_mark_paid', ids: ids.join(',') };
                        }
                        if (btn) {
                            btn.disabled = true;
                            btn.textContent = 'Processing…';
                        }
                        fetch(payUrl, {
                            method: 'POST',
                            headers: jsonHeaders(),
                            credentials: 'same-origin',
                            body: JSON.stringify(payload),
                        })
                            .then((r) => r.json())
                            .then((d) => {
                                if (d.success) window.location.reload();
                                else {
                                    alert(d.message || 'Failed');
                                    if (btn) {
                                        btn.disabled = false;
                                        btn.textContent = '✓ Mark paid';
                                    }
                                }
                            })
                            .catch(() => {
                                if (btn) {
                                    btn.disabled = false;
                                    btn.textContent = '✓ Mark paid';
                                }
                            });
                    });

                    document.getElementById('inv-bulk-remind')?.addEventListener('click', () => {
                        if (invBulkAllMatching) {
                            alert('WhatsApp reminders open from rows on this page only. Clear “select all matching” and select specific rows.');
                            return;
                        }
                        const rows = checks()
                            .filter((c) => c.checked)
                            .map((c) => c.closest('tr'));
                        let opened = 0;
                        rows.forEach((row) => {
                            const url = row?.getAttribute('data-inv-wa') || '';
                            if (url.indexOf('wa.me') !== -1) {
                                window.open(url, '_blank');
                                opened++;
                            }
                        });
                        if (!opened) alert('No WhatsApp numbers found for selected invoices.');
                    });

                    document.getElementById('inv-bulk-csv')?.addEventListener('click', () => {
                        if (invBulkAllMatching) {
                            const u = new URL(exportUrl, window.location.origin);
                            const f = getFilters();
                            Object.keys(f).forEach((k) => {
                                const v = f[k];
                                if (v !== '' && v !== null && v !== undefined) u.searchParams.set(k, String(v));
                            });
                            u.searchParams.set('format', 'csv');
                            window.location.href = u.pathname + u.search;
                            return;
                        }
                        const ids = checks()
                            .filter((c) => c.checked)
                            .map((c) => c.value)
                            .join(',');
                        if (!ids) return;
                        window.location.href = exportUrl + (exportUrl.indexOf('?') === -1 ? '?' : '&') + 'ids=' + encodeURIComponent(ids);
                    });

                    document.getElementById('inv-bulk-clear')?.addEventListener('click', () => {
                        invBulkAllMatching = false;
                        checks().forEach((c) => {
                            c.checked = false;
                        });
                        if (selectAll) selectAll.checked = false;
                        updateBulk();
                    });

                    const keysDialog = document.getElementById('inv-keys-dialog');
                    document.getElementById('inv-keys-close')?.addEventListener('click', () => keysDialog?.close());

                    const modal = document.getElementById('inv-pay-modal');
                    const payForm = document.getElementById('inv-pay-form');
                    const paySubmit = document.getElementById('inv-pay-submit');

                    document.getElementById('inv-pay-cancel')?.addEventListener('click', () => modal?.close());
                    modal?.addEventListener('click', (e) => {
                        if (e.target === modal) modal.close();
                    });

                    document.addEventListener('click', (e) => {
                        const t = e.target;
                        if (!(t instanceof Element)) return;
                        const btn = t.closest('.inv-open-pay');
                        if (!btn) return;
                        e.stopPropagation();
                        const id = btn.getAttribute('data-inv-id');
                        const num = btn.getAttribute('data-inv-num') || '';
                        const bal = btn.getAttribute('data-inv-bal') || '0';
                        const idEl = document.getElementById('inv-pay-id');
                        const numEl = document.getElementById('inv-pay-num');
                        if (idEl) idEl.value = id || '';
                        if (numEl) numEl.textContent = num;
                        const amt = document.getElementById('inv-pay-amt');
                        if (amt) amt.value = parseFloat(bal).toFixed(2);
                        modal?.showModal();
                    });

                    payForm?.addEventListener('submit', (e) => {
                        e.preventDefault();
                        if (paySubmit) {
                            paySubmit.disabled = true;
                            paySubmit.textContent = 'Saving…';
                        }
                        const fd = new FormData(payForm);
                        const payload = {
                            action: 'record_payment',
                            invoice_id: parseInt(document.getElementById('inv-pay-id').value, 10),
                            amount: parseFloat(fd.get('amount')),
                            payment_mode: fd.get('payment_mode'),
                            payment_type: fd.get('payment_type'),
                            notes: fd.get('notes') || '',
                        };
                        fetch(payUrl, {
                            method: 'POST',
                            headers: jsonHeaders(),
                            credentials: 'same-origin',
                            body: JSON.stringify(payload),
                        })
                            .then((r) => r.json())
                            .then((d) => {
                                if (d.success) {
                                    modal?.close();
                                    window.location.reload();
                                } else {
                                    alert(d.message || 'Could not save payment.');
                                    if (paySubmit) {
                                        paySubmit.disabled = false;
                                        paySubmit.textContent = 'Save payment';
                                    }
                                }
                            })
                            .catch(() => {
                                if (paySubmit) {
                                    paySubmit.disabled = false;
                                    paySubmit.textContent = 'Save payment';
                                }
                            });
                    });

                    document.addEventListener('keydown', (e) => {
                        if ((e.ctrlKey || e.metaKey) && e.key === 'k') {
                            e.preventDefault();
                            document.getElementById('inv-q')?.focus();
                            return;
                        }
                        if ((e.ctrlKey || e.metaKey) && e.key === 'n' && document.querySelector('.inv-fab')) {
                            e.preventDefault();
                            document.querySelector('.inv-fab')?.click();
                            return;
                        }
                        const t = e.target;
                        if (t instanceof Element && isTypingContext(t)) {
                            if (e.key === '?' && !t.closest('input, textarea')) {
                                /* allow */
                            } else if (e.key !== 'Escape') {
                                return;
                            }
                        }
                        if (e.key === '/' && !e.ctrlKey && !e.metaKey) {
                            const tag = (t && t instanceof HTMLElement && t.tagName) || '';
                            if (tag !== 'INPUT' && tag !== 'TEXTAREA' && tag !== 'SELECT') {
                                e.preventDefault();
                                document.getElementById('inv-q')?.focus();
                            }
                            return;
                        }
                        if (e.key === '?' && !e.ctrlKey && !e.metaKey) {
                            const tag = (t && t instanceof HTMLElement && t.tagName) || '';
                            if (tag !== 'INPUT' && tag !== 'TEXTAREA') {
                                e.preventDefault();
                                keysDialog?.showModal();
                            }
                            return;
                        }
                        if (keysDialog?.open && e.key === 'Escape') {
                            keysDialog.close();
                            return;
                        }
                        const rows = dataRows();
                        if (!rows.length) return;
                        if (document.querySelector('dialog[open]')) return;
                        if (e.key === 'j' || e.key === 'J') {
                            if (isTypingContext(t instanceof Element ? t : null)) return;
                            e.preventDefault();
                            setKbdFocus(kbdRow < 0 ? 0 : Math.min(kbdRow + 1, rows.length - 1));
                        }
                        if (e.key === 'k' || e.key === 'K') {
                            if (isTypingContext(t instanceof Element ? t : null)) return;
                            e.preventDefault();
                            setKbdFocus(kbdRow <= 0 ? 0 : Math.max(0, kbdRow - 1));
                        }
                        if (e.key === 'Enter' && kbdRow >= 0 && rows[kbdRow]) {
                            if (isTypingContext(t instanceof Element ? t : null)) return;
                            const href = rows[kbdRow].getAttribute('data-inv-href');
                            if (href) window.location.href = href;
                        }
                    });
                })();
            </script>
        @endpush
    @endif
@endsection
