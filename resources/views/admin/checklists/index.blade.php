@php
    $itemsTextForEdit = '';
    if ($edit) {
        $raw = $edit->items ?? '[]';
        if (is_string($raw)) {
            $arr = json_decode($raw, true);
        } else {
            $arr = is_array($raw) ? $raw : [];
        }
        $itemsTextForEdit = is_array($arr) ? implode("\n", $arr) : '';
    }
    $isActiveDefault = $edit ? (! empty($edit->is_active) ? '1' : '0') : '1';

    $divBadge = [
        'GC' => ['bg' => 'rgba(255,238,50,0.14)', 'fg' => '#FFEE32', 'bd' => 'rgba(255,238,50,0.35)'],
        'CP' => ['bg' => 'rgba(124,58,237,0.14)', 'fg' => '#a78bfa', 'bd' => 'rgba(124,58,237,0.4)'],
        'DC' => ['bg' => 'rgba(5,150,105,0.14)', 'fg' => '#34d399', 'bd' => 'rgba(5,150,105,0.35)'],
        'AU' => ['bg' => 'rgba(217,119,6,0.14)', 'fg' => '#fbbf24', 'bd' => 'rgba(217,119,6,0.4)'],
    ];
@endphp
@extends('layouts.shell-invoice', ['mobileNavActive' => 'checklists'])

@section('title', 'Job checklists — SST Ventures OS')

@section('content')
    <div class="inv-list-page inv-shell-body cl-admin-page">
        @include('admin.partials.breadcrumb', [
            'segments' => [
                ['label' => 'Job checklists'],
            ],
        ])

        <header class="inv-shell-topbar cl-reveal" aria-label="Job checklist templates">
            <div class="inv-shell-topbar-text">
                <div class="inv-shell-topbar-title">Job checklist templates</div>
                <div class="inv-shell-topbar-sub">
                    @if ($hasTable)
                        FlowChat field checklists, matched by division and service type.
                        @if ($filterActive ?? false)
                            Showing <strong>{{ $filteredCount }}</strong> of <strong>{{ $templatesTotal }}</strong> templates.
                        @else
                            <strong>{{ $templatesTotal }}</strong> template{{ $templatesTotal !== 1 ? 's' : '' }} total.
                        @endif
                    @else
                        Configure templates after migrations are applied.
                    @endif
                </div>
            </div>
        </header>

        @if (! $hasTable)
            <x-card class="cl-reveal">
                <p class="text-[0.8125rem] leading-relaxed text-amber-100" role="status">
                    The <code class="rounded bg-black/20 px-1.5">job_checklist_templates</code> table is missing. Run
                    <code class="rounded bg-black/20 px-1.5">php artisan migrate</code> (or apply your legacy migration).
                </p>
            </x-card>
        @else
            <div class="cl-stat-grid cl-reveal">
                <div class="inv-stat-card inv-stat-card--s1">
                    <div class="text-2xl font-extrabold tracking-tight text-[var(--text)]">{{ $tplCount }}</div>
                    <div class="mt-1 text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Templates</div>
                </div>
                <div class="inv-stat-card inv-stat-card--s2">
                    <div class="text-2xl font-extrabold tracking-tight text-[var(--text)]">{{ $activeTpl }}</div>
                    <div class="mt-1 text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Active</div>
                </div>
                <div class="inv-stat-card inv-stat-card--s3">
                    <div class="text-2xl font-extrabold tracking-tight text-[var(--text)]">{{ $inactiveTpl }}</div>
                    <div class="mt-1 text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Inactive</div>
                </div>
            </div>

            @if (session('success'))
                <x-card
                    class="cl-reveal border-emerald-500/35 bg-emerald-500/10"
                    data-flash="1"
                >
                    <div class="flex items-start gap-3">
                        <p class="flex-1 text-[0.8125rem] leading-relaxed text-emerald-100" role="status">{{ session('success') }}</p>
                        <button type="button" class="cl-flash-dismiss" data-cl-dismiss aria-label="Dismiss">✕</button>
                    </div>
                </x-card>
            @endif

            @if (session('error'))
                <x-card
                    class="cl-reveal border-red-500/35 bg-red-500/10"
                    data-flash="1"
                >
                    <div class="flex items-start gap-3">
                        <p class="flex-1 text-[0.8125rem] leading-relaxed text-red-200" role="alert">{{ session('error') }}</p>
                        <button type="button" class="cl-flash-dismiss" data-cl-dismiss aria-label="Dismiss">✕</button>
                    </div>
                </x-card>
            @endif

            @if ($errors->any())
                <x-card class="cl-reveal border-amber-500/30 bg-amber-500/10">
                    <p class="font-semibold text-[0.8125rem] text-amber-100">Please fix the following:</p>
                    <ul class="mt-2 list-inside list-disc space-y-1 text-[0.8125rem] leading-relaxed text-amber-100">
                        @foreach ($errors->all() as $err)
                            <li>{{ $err }}</li>
                        @endforeach
                    </ul>
                </x-card>
            @endif

            <x-card flush class="cl-reveal overflow-hidden">
                <div class="cl-card-header">
                    @if ($isEditing)
                        <div class="cl-card-header__icon" aria-hidden="true">
                            <svg class="cl-icon h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                            </svg>
                        </div>
                    @else
                        <div class="cl-card-header__icon" aria-hidden="true">
                            <svg class="cl-icon h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4" />
                            </svg>
                        </div>
                    @endif
                    <div class="cl-card-header__body">
                        <p class="cl-section-label">Template</p>
                        <h2 class="cl-section-title">{{ $isEditing ? 'Edit template' : 'New template' }}</h2>
                        <p class="cl-section-desc">
                            Service type must match <code class="rounded bg-black/15 px-1.5 py-0.5 font-mono text-[0.7rem]">jobs.service_type</code> exactly so new jobs receive this checklist automatically.
                        </p>
                    </div>
                </div>
                <div class="space-y-6 px-6 py-6">
                    @if ($divisions->isEmpty())
                        <div class="cl-empty rounded-xl border border-dashed border-[var(--border)] bg-[var(--surface2)]/40">
                            <div class="cl-empty-icon" aria-hidden="true">
                                <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z" />
                                </svg>
                            </div>
                            <strong class="mb-1 block text-[0.9375rem] font-bold text-[var(--text)]">No active divisions</strong>
                            <p class="mx-auto max-w-md text-[0.8125rem] leading-relaxed text-[var(--muted)]">Add divisions first, then return here to create checklist templates.</p>
                        </div>
                    @else
                        <form id="cl-checklist-form" action="{{ route('admin.checklists.store') }}" method="post" class="cl-form space-y-6">
                            @csrf
                            <input type="hidden" name="form_action" value="save">
                            <input type="hidden" name="id" value="{{ (int) ($edit->id ?? 0) }}">
                            <input type="hidden" name="ret_q" value="{{ request('q') }}">
                            <input type="hidden" name="ret_division" value="{{ request('division') }}">
                            <input type="hidden" name="ret_status" value="{{ request('status') }}">

                            <div class="cl-form-fields">
                                <div class="grid grid-cols-1 gap-5 md:grid-cols-2 md:gap-x-6 md:gap-y-5">
                                    <x-select label="Division" name="division_id" id="cl_div" required>
                                        @foreach ($divisions as $d)
                                            <option value="{{ (int) $d->id }}" @selected($edit && (int) $edit->division_id === (int) $d->id)>
                                                {{ $d->short_code }} — {{ $d->name }}
                                            </option>
                                        @endforeach
                                    </x-select>

                                    <x-input
                                        label="Service type"
                                        name="service_type"
                                        id="cl_svc"
                                        type="text"
                                        required
                                        value="{{ old('service_type', $edit->service_type ?? '') }}"
                                        placeholder="e.g. CCTV Installation"
                                        autocomplete="off"
                                        hint="Must match the job’s service type field exactly (case and spacing)."
                                        hintClass="cl-field-hint"
                                    />

                                    <div class="md:col-span-2">
                                        <x-input
                                            label="Title"
                                            name="title"
                                            id="cl_title"
                                            type="text"
                                            required
                                            value="{{ old('title', $edit->title ?? '') }}"
                                            placeholder="Shown in FlowChat when the checklist loads"
                                            hint="Keep it short and descriptive for field staff."
                                            hintClass="cl-field-hint"
                                        />
                                    </div>

                                    <div class="md:col-span-2">
                                        <x-textarea
                                            label="Checklist lines"
                                            name="items_text"
                                            id="cl_items"
                                            rows="10"
                                            required
                                            placeholder="Enter one task per line"
                                            hint="Each line becomes one checklist item for the field team."
                                            hintClass="cl-field-hint"
                                            class="cl-form-textarea"
                                        >{{ old('items_text', $itemsTextForEdit) }}</x-textarea>
                                        <p id="cl_line_meta" class="cl-line-meta mt-2 flex flex-wrap items-baseline gap-x-2 gap-y-1" aria-live="polite">
                                            <span id="cl_line_count" class="cl-line-count">0 tasks</span>
                                            <span class="text-[var(--border)]" aria-hidden="true">·</span>
                                            <span>Monospace area above — one line per task.</span>
                                        </p>
                                    </div>
                                </div>
                            </div>

                            <div class="cl-active-row">
                                <div class="min-w-0 flex-1">
                                    <span class="cl-active-row__title">Active template</span>
                                    <span class="cl-active-row__sub">When off, this template is not applied to new jobs. You can turn it on anytime.</span>
                                </div>
                                <div class="cl-active-row__check">
                                    <input type="hidden" name="is_active" value="0">
                                    <input
                                        type="checkbox"
                                        name="is_active"
                                        id="cl_active"
                                        value="1"
                                        class="cl-active-row__input"
                                        aria-label="Template is active"
                                        @checked(old('is_active', $isActiveDefault) === '1')
                                    />
                                </div>
                            </div>

                            <div class="cl-form-actions">
                                <button type="submit" class="cl-btn cl-btn--primary">
                                    {{ $isEditing ? 'Save changes' : 'Save template' }}
                                </button>
                                @if ($isEditing)
                                    <a
                                        href="{{ route('admin.checklists.index', request()->except('edit')) }}"
                                        class="cl-btn cl-btn--outline"
                                    >
                                        Cancel
                                    </a>
                                @endif
                            </div>
                        </form>
                    @endif
                </div>
            </x-card>

            <div class="flowos-data-table cl-reveal">
                <div class="flowos-data-table__toolbar cl-data-toolbar">
                    <div class="cl-toolbar-intro">
                        <p class="cl-section-label">Library</p>
                        <h2 class="cl-section-title">All templates</h2>
                    </div>
                    <form method="get" action="{{ route('admin.checklists.index') }}" class="cl-toolbar w-full min-w-0">
                        <div class="cl-toolbar-field cl-toolbar-field--grow">
                            <label class="cl-toolbar-label" for="cl_filter_q">Search</label>
                            <input
                                id="cl_filter_q"
                                class="cl-toolbar-input"
                                type="search"
                                name="q"
                                value="{{ $filterQ }}"
                                placeholder="Title, service type, division code…"
                                autocomplete="off"
                                aria-label="Search templates"
                            />
                        </div>
                        <div class="cl-toolbar-field">
                            <label class="cl-toolbar-label" for="cl_filter_div">Division</label>
                            <select id="cl_filter_div" class="cl-toolbar-select" name="division" aria-label="Filter by division">
                                <option value="">All divisions</option>
                                @foreach ($divisions as $d)
                                    <option value="{{ (int) $d->id }}" @selected((string) $filterDivision === (string) $d->id)>
                                        {{ $d->short_code }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="cl-toolbar-field">
                            <label class="cl-toolbar-label" for="cl_filter_status">Status</label>
                            <select id="cl_filter_status" class="cl-toolbar-select" name="status" aria-label="Filter by status">
                                <option value="all" @selected($filterStatus === 'all')>All</option>
                                <option value="active" @selected($filterStatus === 'active')>Active</option>
                                <option value="inactive" @selected($filterStatus === 'inactive')>Inactive</option>
                            </select>
                        </div>
                        <div class="cl-toolbar-actions">
                            <button type="submit" class="cl-btn cl-btn--primary">Apply filters</button>
                            @if ($filterActive)
                                <a href="{{ route('admin.checklists.index') }}" class="cl-btn cl-btn--outline">Clear</a>
                            @endif
                        </div>
                    </form>
                </div>
                @if ($templates->isEmpty())
                    <div class="cl-empty">
                        @if ($templatesTotal === 0)
                            <div class="cl-empty-icon" aria-hidden="true">
                                <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                                </svg>
                            </div>
                            <strong class="mb-2 block text-[0.9375rem] font-bold text-[var(--text)]">No templates yet</strong>
                            <p class="mx-auto max-w-md text-[0.8125rem] leading-relaxed text-[var(--muted)]">Create a template in the section above. Each line becomes one task for the field team in FlowChat.</p>
                        @else
                            <div class="cl-empty-icon" aria-hidden="true">
                                <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-5.197-5.197m0 0A7.5 7.5 0 105.196 5.196a7.5 7.5 0 0010.607 10.607z" />
                                </svg>
                            </div>
                            <strong class="mb-2 block text-[0.9375rem] font-bold text-[var(--text)]">No matching templates</strong>
                            <p class="mx-auto max-w-md text-[0.8125rem] leading-relaxed text-[var(--muted)]">Adjust search or filters, or clear to show all {{ $templatesTotal }} template{{ $templatesTotal !== 1 ? 's' : '' }}.</p>
                            <a href="{{ route('admin.checklists.index') }}" class="cl-btn cl-btn--outline mt-5">Clear filters</a>
                        @endif
                    </div>
                @else
                    <div class="flowos-data-table__scroll cl-table-scroll">
                        <table class="cl-table min-w-[920px] w-full">
                            <thead>
                                <tr>
                                    <th class="whitespace-nowrap px-4 py-2.5 text-left text-[10px] font-bold uppercase tracking-wider text-[var(--muted)]">Division</th>
                                    <th class="whitespace-nowrap px-4 py-2.5 text-left text-[10px] font-bold uppercase tracking-wider text-[var(--muted)]">Service type</th>
                                    <th class="whitespace-nowrap px-4 py-2.5 text-left text-[10px] font-bold uppercase tracking-wider text-[var(--muted)]">Title</th>
                                    <th class="whitespace-nowrap px-4 py-2.5 text-left text-[10px] font-bold uppercase tracking-wider text-[var(--muted)]">Items</th>
                                    <th class="whitespace-nowrap px-4 py-2.5 text-left text-[10px] font-bold uppercase tracking-wider text-[var(--muted)]">Status</th>
                                    <th class="whitespace-nowrap px-4 py-2.5 text-right text-[10px] font-bold uppercase tracking-wider text-[var(--muted)]">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($templates as $t)
                                    @php
                                        $code = (string) ($t->div_code ?? '');
                                        $badge = $divBadge[$code] ?? ['bg' => 'rgba(148,163,184,0.12)', 'fg' => 'var(--text)', 'bd' => 'var(--border)'];
                                    @endphp
                                    <tr>
                                        <td class="px-4 py-3">
                                            <span
                                                class="cl-div-chip"
                                                style="--bg: {{ $badge['bg'] }}; --fg: {{ $badge['fg'] }}; --bd: {{ $badge['bd'] }};"
                                            >{{ $code }}</span>
                                        </td>
                                        <td class="px-4 py-3 text-[0.8125rem] leading-snug text-[var(--text)]">{{ $t->service_type }}</td>
                                        <td class="max-w-[220px] px-4 py-3 text-[0.8125rem] leading-snug text-[var(--text)] sm:max-w-xs">
                                            <span class="line-clamp-2" title="{{ $t->title }}">{{ $t->title }}</span>
                                        </td>
                                        <td class="whitespace-nowrap px-4 py-3">
                                            <span class="inline-flex rounded-md border border-[var(--border)] bg-[var(--surface2)] px-2 py-0.5 font-mono text-[11px] font-bold text-[var(--muted)]">{{ (int) ($t->item_count ?? 0) }}</span>
                                        </td>
                                        <td class="px-4 py-3">
                                            @if (! empty($t->is_active))
                                                <span class="inline-flex rounded-full border border-emerald-500/35 bg-emerald-500/15 px-2.5 py-0.5 text-[11px] font-bold text-emerald-300">Active</span>
                                            @else
                                                <span class="inline-flex rounded-full border border-[var(--border)] bg-[var(--surface2)] px-2.5 py-0.5 text-[11px] font-bold text-[var(--muted)]">Inactive</span>
                                            @endif
                                        </td>
                                        <td class="px-4 py-3 text-right">
                                            <div class="flex flex-wrap items-center justify-end gap-1">
                                                <a
                                                    href="{{ route('admin.checklists.index', array_merge(request()->query(), ['edit' => $t->id])) }}"
                                                    class="cl-btn cl-btn--ghost"
                                                >Edit</a>
                                                <span class="px-0.5 text-[var(--border)]" aria-hidden="true">·</span>
                                                <form
                                                    method="post"
                                                    action="{{ route('admin.checklists.duplicate') }}"
                                                    class="inline"
                                                    onsubmit="return confirm('Duplicate this template? The copy starts inactive.');"
                                                >
                                                    @csrf
                                                    <input type="hidden" name="id" value="{{ (int) $t->id }}">
                                                    <input type="hidden" name="ret_q" value="{{ request('q') }}">
                                                    <input type="hidden" name="ret_division" value="{{ request('division') }}">
                                                    <input type="hidden" name="ret_status" value="{{ request('status') }}">
                                                    <button
                                                        type="submit"
                                                        class="cl-btn cl-btn--muted"
                                                        title="Duplicate template"
                                                        aria-label="Duplicate template {{ $t->title }}"
                                                    >
                                                        Duplicate
                                                    </button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        @endif
    </div>

    @if ($hasTable)
        @push('scripts')
            <script>
                document.querySelectorAll('[data-cl-dismiss]').forEach(function (btn) {
                    btn.addEventListener('click', function () {
                        var card = btn.closest('[data-flash]');
                        if (card) card.remove();
                    });
                });
                (function () {
                    var ta = document.getElementById('cl_items');
                    var out = document.getElementById('cl_line_count');
                    if (!ta || !out) return;
                    function count() {
                        var lines = ta.value.split(/\r?\n/).map(function (l) { return l.trim(); }).filter(Boolean);
                        var n = lines.length;
                        out.textContent = n + ' task' + (n !== 1 ? 's' : '');
                    }
                    ta.addEventListener('input', count);
                    count();
                })();
            </script>
        @endpush
    @endif
@endsection
