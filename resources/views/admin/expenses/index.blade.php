@extends('layouts.shell', ['mobileNavActive' => 'expenses'])

@section('title', 'Expenses — SST Ventures OS')

@section('content')
    <div class="admin-page-standard admin-page-stack admin-expenses-page [&_input]:font-[inherit] [&_select]:font-[inherit]">
    @include('admin.partials.page_intro', [
        'segments' => [['label' => 'Expenses']],
        'title' => 'Expenses',
        'subtitle' => $monthLabel.' · Total ₹'.number_format($grandTotal, 2),
    ])

        @if (session('success'))
            <div class="mb-4 rounded-lg border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-[13px] text-emerald-200" role="status">
                {{ session('success') }}
            </div>
        @endif
        @if (session('error'))
            <div class="mb-4 rounded-lg border border-red-500/30 bg-red-500/10 px-4 py-3 text-[13px] text-red-200" role="alert">
                {{ session('error') }}
            </div>
        @endif

        {{-- Stats --}}
        <div class="admin-expenses-summary">
            <div class="relative overflow-hidden rounded-[var(--radius,12px)] border border-[var(--border)] bg-[var(--surface)] p-4 before:absolute before:inset-x-0 before:top-0 before:h-[3px] before:bg-gradient-to-r before:from-amber-500 before:to-orange-600">
                <div class="text-2xl font-extrabold text-[var(--text)]">₹{{ number_format($empTotal, 2) }}</div>
                <div class="mt-1 text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Employee expenses</div>
            </div>
            <div class="relative overflow-hidden rounded-[var(--radius,12px)] border border-[var(--border)] bg-[var(--surface)] p-4 before:absolute before:inset-x-0 before:top-0 before:h-[3px] before:bg-gradient-to-r before:from-violet-600 before:to-pink-600">
                <div class="text-2xl font-extrabold text-[var(--text)]">₹{{ number_format($infraTotal, 2) }}</div>
                <div class="mt-1 text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Infrastructure</div>
            </div>
            <div class="relative overflow-hidden rounded-[var(--radius,12px)] border border-[var(--border)] bg-[var(--surface)] p-4 before:absolute before:inset-x-0 before:top-0 before:h-[3px] before:bg-gradient-to-r before:from-[var(--accent)] before:to-[var(--accent-secondary)]">
                <div class="text-2xl font-extrabold text-[var(--text)]">₹{{ number_format($jobTotal, 2) }}</div>
                <div class="mt-1 text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Job expenses</div>
            </div>
            <div class="relative overflow-hidden rounded-[var(--radius,12px)] border border-[var(--border)] bg-[var(--surface)] p-4 before:absolute before:inset-x-0 before:top-0 before:h-[3px] before:bg-gradient-to-r before:from-emerald-500 before:to-emerald-700">
                <div class="text-2xl font-extrabold text-[var(--text)]">₹{{ number_format($grandTotal, 2) }}</div>
                <div class="mt-1 text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Total this month</div>
            </div>
        </div>

        {{-- Filters & tabs --}}
        <div class="admin-expenses-toolbar">
            <form
                method="get"
                action="{{ route('admin.expenses.index') }}"
                class="flex flex-wrap items-center gap-2"
                x-data
                x-ref="monthForm"
            >
                <input type="hidden" name="tab" value="{{ $filterTab }}">
                <label for="expense-month" class="text-[12px] font-medium text-[var(--text)]">Month</label>
                <input
                    id="expense-month"
                    type="month"
                    name="month"
                    value="{{ $filterMonth }}"
                    class="w-44 rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2 text-[13px] text-[var(--text)] outline-none focus:border-[var(--accent)] focus:ring-2 focus:ring-[var(--accent-bg)]"
                    x-on:change="$refs.monthForm.submit()"
                >
            </form>
            @php
                $tabQs = ['month' => $filterMonth];
            @endphp
            <div class="admin-tab-row" role="tablist" aria-label="Expense category">
                <a
                    href="{{ route('admin.expenses.index', array_merge($tabQs, ['tab' => 'employee'])) }}"
                    class="admin-tab-row__a {{ $filterTab === 'employee' ? 'admin-tab-row__a--active' : '' }}"
                    @if ($filterTab === 'employee') aria-current="page" @endif
                >Employee</a>
                <a
                    href="{{ route('admin.expenses.index', array_merge($tabQs, ['tab' => 'infra'])) }}"
                    class="admin-tab-row__a {{ $filterTab === 'infra' ? 'admin-tab-row__a--active' : '' }}"
                    @if ($filterTab === 'infra') aria-current="page" @endif
                >Infrastructure</a>
                <a
                    href="{{ route('admin.expenses.index', array_merge($tabQs, ['tab' => 'job'])) }}"
                    class="admin-tab-row__a {{ $filterTab === 'job' ? 'admin-tab-row__a--active' : '' }}"
                    @if ($filterTab === 'job') aria-current="page" @endif
                >Job</a>
            </div>
        </div>

        @if ($filterTab === 'infra' && $hasInfrastructureExpensesTable)
            <section class="mb-6 overflow-hidden rounded-[var(--radius,12px)] border border-[var(--border)] bg-[var(--surface)] p-5">
                <h2 class="mb-4 text-[14px] font-bold text-[var(--text)]">Add infrastructure expense</h2>
                <form action="{{ route('admin.expenses.infrastructure.store') }}" method="post" class="space-y-3.5">
                    @csrf
                    <div class="grid gap-3.5 sm:grid-cols-2">
                        <div class="flex flex-col gap-1.5">
                            <label class="text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Category <span class="text-red-400">*</span></label>
                            <select name="category" required class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px] text-[var(--text)] outline-none focus:border-[var(--accent)] focus:ring-2 focus:ring-[var(--accent-bg)]">
                                @foreach ($infraCategories as $cat)
                                    <option value="{{ $cat }}" @selected(old('category', $infraCategories[0] ?? '') === $cat)>{{ $cat }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="flex flex-col gap-1.5">
                            <label class="text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Sub-category</label>
                            <input type="text" name="sub_category" value="{{ old('sub_category') }}" placeholder="Optional" class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px] text-[var(--text)] outline-none focus:border-[var(--accent)] focus:ring-2 focus:ring-[var(--accent-bg)]">
                        </div>
                    </div>
                    <div class="flex flex-col gap-1.5">
                        <label class="text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Description <span class="text-red-400">*</span></label>
                        <input type="text" name="description" value="{{ old('description') }}" required placeholder="e.g. Monthly rent payment" class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px] text-[var(--text)] outline-none focus:border-[var(--accent)] focus:ring-2 focus:ring-[var(--accent-bg)]">
                    </div>
                    <div class="grid gap-3.5 sm:grid-cols-2">
                        <div class="flex flex-col gap-1.5">
                            <label class="text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Amount (₹) <span class="text-red-400">*</span></label>
                            <input type="number" name="amount" value="{{ old('amount') }}" step="0.01" min="0.01" required placeholder="0.00" class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px] text-[var(--text)] outline-none focus:border-[var(--accent)] focus:ring-2 focus:ring-[var(--accent-bg)]">
                        </div>
                        <div class="flex flex-col gap-1.5">
                            <label class="text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Date</label>
                            <input type="date" name="expense_date" value="{{ old('expense_date', now()->format('Y-m-d')) }}" class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px] text-[var(--text)] outline-none focus:border-[var(--accent)] focus:ring-2 focus:ring-[var(--accent-bg)]">
                        </div>
                    </div>
                    <div class="flex flex-col gap-1.5">
                        <label class="text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Division</label>
                        <select name="division_id" class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px] text-[var(--text)] outline-none focus:border-[var(--accent)] focus:ring-2 focus:ring-[var(--accent-bg)]">
                            <option value="">— All / General —</option>
                            @foreach ($divisionsForSelect as $id => $code)
                                <option value="{{ $id }}" @selected((string) old('division_id') === (string) $id)>{{ $code }}</option>
                            @endforeach
                        </select>
                    </div>
                    @if ($errors->any())
                        <div class="rounded-lg border border-amber-500/30 bg-amber-500/10 px-3 py-2 text-[12px] text-amber-100">
                            {{ $errors->first() }}
                        </div>
                    @endif
                    <button type="submit" class="rounded-lg bg-[var(--accent-secondary)] px-5 py-2.5 text-[13px] font-bold text-[var(--on-accent)] transition hover:bg-[var(--accent)]">
                        Add expense
                    </button>
                </form>
            </section>
        @endif

        @if ($filterTab === 'employee')
            <section class="flowos-data-table">
                <div class="flowos-data-table__toolbar text-[13px] font-semibold text-[var(--text)]">
                    @if ($employeeExpenses)
                        Employee expenses ({{ $employeeExpenses->total() }} entries)
                    @else
                        Employee expenses
                    @endif
                </div>
                @if (! $hasEmployeeExpensesTable || ! $employeeExpenses)
                    <p class="px-4 py-16 text-center text-[15px] leading-relaxed text-[var(--muted)]">The employee_expenses table is not available.</p>
                @elseif ($employeeExpenses->isEmpty())
                    <p class="px-4 py-16 text-center text-[15px] leading-relaxed text-[var(--muted)]">No employee expenses for {{ $monthLabel }}.</p>
                @else
                    <div class="flowos-data-table__scroll">
                        <table class="w-full min-w-[720px] border-collapse text-left text-[13px]">
                            <thead>
                                <tr class="border-b border-[var(--border)] bg-[var(--surface2)] text-[10px] font-bold uppercase tracking-wider text-[var(--muted)]">
                                    <th class="px-3 py-2.5">Date</th>
                                    <th class="px-3 py-2.5">Employee</th>
                                    <th class="px-3 py-2.5">Type</th>
                                    <th class="px-3 py-2.5">Job</th>
                                    <th class="px-3 py-2.5">Amount</th>
                                    <th class="px-3 py-2.5">Notes</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($employeeExpenses as $e)
                                    @php
                                        $tc = $expenseTypeIcons[$e->expense_type ?? ''] ?? $expenseTypeIcons['Other'];
                                        $tcTw = $tc['tw'] ?? 'border-gray-600 bg-gray-800 text-gray-400';
                                    @endphp
                                    <tr class="border-b border-[var(--border)] last:border-0 hover:bg-[var(--surface2)]/50">
                                        <td class="px-3 py-3 whitespace-nowrap">{{ $e->created_at ? \Illuminate\Support\Carbon::parse($e->created_at)->format('d M Y') : '—' }}</td>
                                        <td class="px-3 py-3">{{ $e->employee_name ?? 'N/A' }}</td>
                                        <td class="px-3 py-3">
                                            <span class="inline-flex rounded-full border px-2.5 py-0.5 text-[10px] font-bold {{ $tcTw }}">
                                                {{ $tc['icon'] }} {{ $e->expense_type ?? '—' }}
                                            </span>
                                        </td>
                                        <td class="px-3 py-3">{{ $e->job_number ?? '—' }}</td>
                                        <td class="px-3 py-3 font-bold">₹{{ number_format((float) ($e->amount ?? 0), 2) }}</td>
                                        <td class="px-3 py-3 text-[12px] text-[var(--muted)]">{{ $e->notes ?? '' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    @if ($employeeExpenses->hasPages())
                        <div class="flowos-data-table__footer flex justify-end">
                            <div class="flowos-pagination-wrap">{{ $employeeExpenses->links() }}</div>
                        </div>
                    @endif
                @endif
            </section>
        @endif

        @if ($filterTab === 'infra')
            <section class="flowos-data-table">
                <div class="flowos-data-table__toolbar text-[13px] font-semibold text-[var(--text)]">
                    @if ($infraExpenses)
                        Infrastructure expenses ({{ $infraExpenses->total() }} entries)
                    @else
                        Infrastructure expenses
                    @endif
                </div>
                @if (! $hasInfrastructureExpensesTable || ! $infraExpenses)
                    <p class="px-4 py-12 text-center text-[13px] text-[var(--muted)]">The infrastructure_expenses table is not available.</p>
                @elseif ($infraExpenses->isEmpty())
                    <p class="px-4 py-12 text-center text-[13px] text-[var(--muted)]">No infrastructure expenses for {{ $monthLabel }}.</p>
                @else
                    <div class="flowos-data-table__scroll">
                        <table class="w-full min-w-[760px] border-collapse text-left text-[13px]">
                            <thead>
                                <tr class="border-b border-[var(--border)] bg-[var(--surface2)] text-[10px] font-bold uppercase tracking-wider text-[var(--muted)]">
                                    <th class="px-3 py-2.5">Date</th>
                                    <th class="px-3 py-2.5">Category</th>
                                    <th class="px-3 py-2.5">Description</th>
                                    <th class="px-3 py-2.5">Division</th>
                                    <th class="px-3 py-2.5">Amount</th>
                                    <th class="px-3 py-2.5">Entered by</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($infraExpenses as $ie)
                                    <tr class="border-b border-[var(--border)] last:border-0 hover:bg-[var(--surface2)]/50">
                                        <td class="px-3 py-3 whitespace-nowrap">{{ $ie->expense_date ? \Illuminate\Support\Carbon::parse($ie->expense_date)->format('d M Y') : '—' }}</td>
                                        <td class="px-3 py-3">{{ $ie->category }}{{ $ie->sub_category ? ' / '.$ie->sub_category : '' }}</td>
                                        <td class="px-3 py-3">{{ $ie->description }}</td>
                                        <td class="px-3 py-3">
                                            <span class="inline-flex rounded-full bg-[var(--accent-bg)] px-2.5 py-0.5 text-[10px] font-bold text-[var(--accent)]">{{ $ie->short_code ?? '—' }}</span>
                                        </td>
                                        <td class="px-3 py-3 font-bold">₹{{ number_format((float) ($ie->amount ?? 0), 2) }}</td>
                                        <td class="px-3 py-3 text-[var(--muted)]">{{ $ie->entered_by_name ?? '—' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    @if ($infraExpenses->hasPages())
                        <div class="flowos-data-table__footer flex justify-end">
                            <div class="flowos-pagination-wrap">{{ $infraExpenses->links() }}</div>
                        </div>
                    @endif
                @endif
            </section>
        @endif

        @if ($filterTab === 'job')
            <section class="flowos-data-table">
                <div class="flowos-data-table__toolbar text-[13px] font-semibold text-[var(--text)]">
                    @if ($jobExpenses)
                        Job expenses ({{ $jobExpenses->total() }} entries)
                    @else
                        Job expenses
                    @endif
                </div>
                @if (! $hasJobExpensesTable || ! $jobExpenses)
                    <p class="px-4 py-12 text-center text-[13px] text-[var(--muted)]">The job_expenses table is not available.</p>
                @elseif ($jobExpenses->isEmpty())
                    <p class="px-4 py-12 text-center text-[13px] text-[var(--muted)]">No job expenses for {{ $monthLabel }}.</p>
                @else
                    <div class="flowos-data-table__scroll">
                        <table class="w-full min-w-[800px] border-collapse text-left text-[13px]">
                            <thead>
                                <tr class="border-b border-[var(--border)] bg-[var(--surface2)] text-[10px] font-bold uppercase tracking-wider text-[var(--muted)]">
                                    <th class="px-3 py-2.5">Date</th>
                                    <th class="px-3 py-2.5">Job</th>
                                    <th class="px-3 py-2.5">Division</th>
                                    <th class="px-3 py-2.5">Item</th>
                                    <th class="px-3 py-2.5">Bill</th>
                                    <th class="px-3 py-2.5">Amount</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($jobExpenses as $je)
                                    @php
                                        $item = data_get($je, 'actual_item_name') ?: data_get($je, 'vendor_name_on_bill') ?: '—';
                                        $billPath = data_get($je, 'bill_path');
                                        $billHref = null;
                                        if ($billPath) {
                                            $billHref = str_starts_with($billPath, 'http') ? $billPath : asset(ltrim($billPath, '/'));
                                        }
                                    @endphp
                                    <tr class="border-b border-[var(--border)] last:border-0 hover:bg-[var(--surface2)]/50">
                                        <td class="px-3 py-3 whitespace-nowrap">{{ $je->created_at ? \Illuminate\Support\Carbon::parse($je->created_at)->format('d M Y') : '—' }}</td>
                                        <td class="px-3 py-3">
                                            <a href="{{ route('admin.jobs.index', ['q' => $je->job_number ?? '']) }}" class="font-semibold text-[var(--accent)] no-underline hover:underline">{{ $je->job_number ?? '—' }}</a>
                                        </td>
                                        <td class="px-3 py-3">
                                            <span class="inline-flex rounded-full bg-[var(--accent-bg)] px-2.5 py-0.5 text-[10px] font-bold text-[var(--accent)]">{{ $je->short_code ?? '—' }}</span>
                                        </td>
                                        <td class="px-3 py-3">{{ $item }}</td>
                                        <td class="px-3 py-3">
                                            @if ($billHref)
                                                <a href="{{ $billHref }}" target="_blank" rel="noopener" class="text-[12px] font-semibold text-[var(--accent)] no-underline hover:underline">Open</a>
                                            @else
                                                <span class="text-[var(--muted)]">—</span>
                                            @endif
                                        </td>
                                        <td class="px-3 py-3 font-bold">₹{{ number_format((float) ($je->amount ?? 0), 2) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    @if ($jobExpenses->hasPages())
                        <div class="flowos-data-table__footer flex justify-end">
                            <div class="flowos-pagination-wrap">{{ $jobExpenses->links() }}</div>
                        </div>
                    @endif
                @endif
            </section>
        @endif
    </div>
@endsection
