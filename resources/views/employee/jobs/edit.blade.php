@extends('layouts.shell', [
    'mobileNavActive' => 'jobs',
])

@section('title', ($job->job_number ?? 'Job').' — Edit — SST Ventures OS')

@php
    $j = $job;
    $statusUi = [
        'Pending' => ['icon' => 'clock', 'ring' => 'ring-amber-400/60', 'bg' => 'bg-amber-500/10'],
        'Diagnosing' => ['icon' => 'search', 'ring' => 'ring-sky-400/60', 'bg' => 'bg-sky-500/10'],
        'In Progress' => ['icon' => 'refresh', 'ring' => 'ring-yellow-300/60', 'bg' => 'bg-yellow-300/10'],
        'Ready' => ['icon' => 'sparkles', 'ring' => 'ring-amber-300/60', 'bg' => 'bg-amber-400/10'],
        'On Hold' => ['icon' => 'pause', 'ring' => 'ring-red-400/60', 'bg' => 'bg-red-500/10'],
        'Completed' => ['icon' => 'check', 'ring' => 'ring-emerald-400/60', 'bg' => 'bg-emerald-500/10'],
        'Delivered' => ['icon' => 'package', 'ring' => 'ring-teal-400/60', 'bg' => 'bg-teal-500/10'],
        'Cancelled' => ['icon' => 'ban', 'ring' => 'ring-zinc-400/60', 'bg' => 'bg-zinc-500/10'],
    ];
    $priOpts = [
        'urgent' => 'Urgent',
        'high' => 'High',
        'normal' => 'Normal',
        'low' => 'Low',
    ];
    $tlUi = [
        'status_change' => ['icon' => 'refresh', 'ring' => 'ring-amber-400/40'],
        'note' => ['icon' => 'pen-line', 'ring' => 'ring-zinc-400/40'],
        'file' => ['icon' => 'image', 'ring' => 'ring-violet-400/40'],
        'system' => ['icon' => 'settings', 'ring' => 'ring-amber-400/40'],
    ];
    $assetUrl = static function (?string $path): string {
        if ($path === null || $path === '') {
            return '#';
        }
        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://') || str_starts_with($path, '//')) {
            return $path;
        }

        return asset(ltrim($path, '/'));
    };
@endphp

@section('content')
    <div
        class="space-y-6 pb-24"
        x-data="jobEditSheet({
            initialStatus: @js((string) ($j->status ?? 'Pending')),
            smartStoreUrl: @js($smartNoteStoreUrl ?? ''),
            smartResolveUrlTpl: @js($resolveSmartNoteUrlTpl ?? ''),
            aiUrl: @js($smartNoteAiUrl ?? ''),
            jobMeta: @js([
                'job_number' => (string) ($j->job_number ?? ''),
                'customer_name' => (string) ($j->customer_name ?? ''),
                'service_type' => (string) ($j->service_type ?? ''),
                'status' => (string) ($j->status ?? ''),
            ]),
        })"
    >
        @include('admin.partials.breadcrumb', [
            'breadcrumbRootUrl' => route('employee.dashboard'),
            'breadcrumbRootLabel' => 'Home',
            'segments' => [
                ['label' => 'My jobs', 'url' => route('employee.jobs.index')],
                ['label' => (string) ($j->job_number ?? 'Job'), 'url' => route('employee.jobs.show', $j->id)],
                ['label' => 'Edit'],
            ],
        ])

        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <h1 class="text-lg font-bold text-[var(--text)]">{{ $j->job_number }} — Edit job</h1>
                <p class="mt-1 text-[13px] text-[var(--muted)]">{{ $j->customer_name ?? '—' }} · {{ $j->division_name ?? '—' }}</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <a
                    href="{{ route('employee.jobs.show', $j->id) }}"
                    class="inline-flex items-center rounded-xl border border-[var(--border)] px-4 py-2 text-[13px] font-semibold text-[var(--muted)] no-underline hover:border-[var(--accent-border)] hover:text-[var(--text)]"
                >View</a>
                @if (($j->status ?? '') !== 'Completed')
                    <button
                        type="button"
                        class="inline-flex items-center rounded-xl bg-emerald-600 px-4 py-2 text-[13px] font-bold text-white shadow-sm hover:bg-emerald-500"
                        @click="completeModalOpen = true"
                    >Mark complete</button>
                @endif
            </div>
        </div>

        {{-- Complete modal --}}
        <div
            x-show="completeModalOpen"
            x-cloak
            class="fixed inset-0 z-[120] flex items-center justify-center bg-black/60 p-4"
            @keydown.escape.window="completeModalOpen = false"
            @click.self="completeModalOpen = false"
        >
            <div class="w-full max-w-md rounded-2xl border border-[var(--border)] bg-[var(--surface)] p-6 shadow-2xl">
                <div class="text-[15px] font-bold text-[var(--text)]">Checkout confirmation</div>
                <p class="mt-2 text-[13px] leading-relaxed text-[var(--muted)]">Confirm you have returned all items to the customer.</p>
                <form method="post" action="{{ route('employee.jobs.update', $j->id) }}" class="mt-4 space-y-4">
                    @csrf
                    <input type="hidden" name="action" value="update_status">
                    <input type="hidden" name="status" value="Completed">
                    <label class="flex cursor-pointer items-start gap-3 text-[13px] font-semibold text-[var(--text)]">
                        <input type="checkbox" name="checkout_confirmed" value="1" required class="mt-1 rounded border-[var(--border)]">
                        <span>I have handed back the Bag and Adapter</span>
                    </label>
                    <div class="flex gap-2">
                        <button type="submit" class="min-h-[44px] flex-1 rounded-xl bg-emerald-600 py-2.5 text-[13px] font-bold text-white">Confirm &amp; complete</button>
                        <button type="button" class="rounded-xl border border-[var(--border)] px-4 py-2.5 text-[13px] font-semibold text-[var(--muted)]" @click="completeModalOpen = false">Cancel</button>
                    </div>
                </form>
            </div>
        </div>

        @if (session('success'))
            <div class="rounded-xl border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-[13px] text-emerald-100" role="status">{{ session('success') }}</div>
        @endif
        @if (session('error'))
            <div class="rounded-xl border border-red-500/30 bg-red-500/10 px-4 py-3 text-[13px] text-red-100" role="alert">{{ session('error') }}</div>
        @endif

        {{-- Header card --}}
        <div class="flex flex-col gap-4 rounded-2xl border border-[var(--border)] bg-[var(--surface)] p-5 sm:flex-row sm:items-start sm:justify-between">
            <div class="min-w-0 flex-1">
                <div class="font-mono text-[15px] font-extrabold text-[var(--accent)]">{{ $j->job_number }}</div>
                <div class="mt-1 text-[16px] font-bold text-[var(--text)]">{{ $j->service_type }}</div>
                <div class="mt-2 flex flex-wrap gap-3 text-[12px] text-[var(--muted)]">
                    <span class="inline-flex items-center gap-1.5"><x-flowos-icon name="user" class="h-4 w-4 text-[var(--muted)]" /> {{ $j->customer_name ?? '—' }}</span>
                    @if (! empty($j->area))
                        <span>📍 {{ $j->area }}</span>
                    @endif
                    @if (! empty($j->mobile))
                        <span>📞 {{ $j->mobile }}</span>
                    @endif
                    <span>
                        📅 {{ \Illuminate\Support\Carbon::parse($j->start_time ?? $j->created_at)->format('d M Y') }}
                    </span>
                </div>
            </div>
            <div class="flex flex-col items-start gap-2 sm:items-end">
                <span class="inline-flex items-center gap-1.5 rounded-full border px-3 py-1 text-[12px] font-bold ring-1 {{ \App\Support\EmployeeDashboard::statusBadgeClasses($j->status ?? '') }}">{{ $j->status }}</span>
                <span class="inline-flex rounded-full px-3 py-1 text-[12px] font-bold ring-1 {{ \App\Support\EmployeeDashboard::divisionBadgeClasses($j->short_code ?? '') }}">{{ $j->short_code }}</span>
                <span class="text-[12px] font-semibold text-[var(--muted)]">Priority: {{ $priOpts[$j->priority ?? 'normal'] ?? $j->priority }}</span>
            </div>
        </div>

        <div class="grid gap-6 lg:grid-cols-[1fr_360px]">
            {{-- Left column --}}
            <div class="space-y-6">
                {{-- Status --}}
                <section class="overflow-hidden rounded-2xl border border-[var(--border)] bg-[var(--surface)] shadow-sm">
                    <div class="flex items-center gap-3 border-b border-[var(--border)] px-5 py-4">
                        <span class="flex h-9 w-9 items-center justify-center text-[var(--muted)]" aria-hidden="true"><x-flowos-icon name="refresh" class="h-5 w-5" /></span>
                        <div>
                            <h2 class="text-[14px] font-bold text-[var(--text)]">Update status</h2>
                            <p class="text-[11px] text-[var(--muted)]">Choose status, then save</p>
                        </div>
                    </div>
                    <div class="p-5">
                        <form id="statusForm" method="post" action="{{ route('employee.jobs.update', $j->id) }}" @submit="statusFormSubmit($event)">
                            @csrf
                            <input type="hidden" name="action" value="update_status">
                            <input type="hidden" name="status" x-model="selectedStatus">
                            <div class="grid grid-cols-2 gap-2 sm:grid-cols-4">
                                @foreach ($allowedStatuses as $s)
                                    @php
                                        $ui = $statusUi[$s] ?? ['icon' => 'circle-dot', 'ring' => 'ring-zinc-400/40', 'bg' => 'bg-[var(--surface2)]'];
                                        $activeCls = $ui['ring'].' '.$ui['bg'].' ring-2';
                                        $idleCls = 'border-[var(--border)] bg-[var(--surface2)] text-[var(--muted)] hover:border-[var(--accent-border)]';
                                    @endphp
                                    <button
                                        type="button"
                                        class="rounded-xl border px-2 py-2.5 text-center text-[11px] font-bold transition"
                                        :class="selectedStatus === @js($s) ? @js($activeCls) : @js($idleCls)"
                                        @click="setStatus(@js($s))"
                                    >
                                        <span class="mb-1 flex justify-center text-[var(--muted)]">
                                            <x-flowos-icon :name="$ui['icon']" class="h-5 w-5" />
                                        </span>
                                        {{ $s }}
                                    </button>
                                @endforeach
                            </div>
                            <div
                                x-show="selectedStatus === 'Completed'"
                                x-cloak
                                class="mt-3 rounded-xl border border-amber-500/15 bg-amber-500/10 px-4 py-3"
                            >
                                <label class="flex cursor-pointer items-center gap-2 text-[12px] font-semibold text-[var(--text)]">
                                    <input type="checkbox" name="checkout_confirmed" value="1" x-model="statusCheckout">
                                    I have handed back the Bag and Adapter
                                </label>
                            </div>
                            <button type="submit" class="mt-4 w-full min-h-[44px] rounded-xl bg-gradient-to-r from-violet-600 to-[var(--accent)] py-3 text-[14px] font-bold text-white shadow-lg">Save status</button>
                        </form>
                    </div>
                </section>

                {{-- Edit details --}}
                <section class="overflow-hidden rounded-2xl border border-[var(--border)] bg-[var(--surface)] shadow-sm">
                    <div class="flex items-center gap-3 border-b border-[var(--border)] px-5 py-4">
                        <span class="flex h-9 w-9 items-center justify-center text-[var(--muted)]" aria-hidden="true"><x-flowos-icon name="pen-line" class="h-5 w-5" /></span>
                        <div>
                            <h2 class="text-[14px] font-bold text-[var(--text)]">Edit job details</h2>
                            <p class="text-[11px] text-[var(--muted)]">Service, amounts, device, ETA</p>
                        </div>
                    </div>
                    <div class="p-5">
                        <form method="post" action="{{ route('employee.jobs.update', $j->id) }}" class="space-y-4">
                            @csrf
                            <input type="hidden" name="action" value="edit_job">
                            <div>
                                <label class="mb-1 block text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Service type</label>
                                <input type="text" name="service_type" required value="{{ old('service_type', $j->service_type) }}" class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px] text-[var(--text)] outline-none focus:border-[var(--accent)] focus:ring-2 focus:ring-[var(--accent-bg)]">
                            </div>
                            <div>
                                <label class="mb-1 block text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Description</label>
                                <textarea name="description" rows="4" class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px] text-[var(--text)] outline-none focus:border-[var(--accent)] focus:ring-2 focus:ring-[var(--accent-bg)]">{{ old('description', $j->description ?? '') }}</textarea>
                            </div>
                            <div class="grid gap-4 sm:grid-cols-2">
                                <div>
                                    <label class="mb-1 block text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Device serial</label>
                                    <input type="text" name="device_serial" value="{{ old('device_serial', $j->device_serial ?? '') }}" class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px]">
                                </div>
                                <div>
                                    <label class="mb-1 block text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Device model</label>
                                    <input type="text" name="device_model" value="{{ old('device_model', $j->device_model ?? '') }}" class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px]">
                                </div>
                            </div>
                            <div>
                                <label class="mb-1 block text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Processor / RAM / specs</label>
                                <input type="text" name="device_specs" value="{{ old('device_specs', $j->device_specs ?? '') }}" class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px]">
                            </div>
                            <div>
                                <label class="mb-1 block text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">ETA (completion)</label>
                                <input
                                    type="datetime-local"
                                    name="eta_datetime"
                                    value="{{ old('eta_datetime', ! empty($j->eta_datetime) ? \Illuminate\Support\Carbon::parse($j->eta_datetime)->format('Y-m-d\TH:i') : '') }}"
                                    class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px]"
                                >
                            </div>
                            <div class="grid gap-4 sm:grid-cols-3">
                                <div>
                                    <label class="mb-1 block text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Total ₹</label>
                                    <input type="number" name="total_amount" step="0.01" min="0" value="{{ old('total_amount', $j->total_amount) }}" class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px]">
                                </div>
                                <div>
                                    <label class="mb-1 block text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Purchase ₹</label>
                                    <input type="number" name="purchase_cost" step="0.01" min="0" value="{{ old('purchase_cost', $j->purchase_cost) }}" class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px]">
                                </div>
                                <div>
                                    <label class="mb-1 block text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Advance ₹</label>
                                    <input type="number" name="advance_paid" step="0.01" min="0" value="{{ old('advance_paid', $j->advance_paid ?? 0) }}" class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px]">
                                </div>
                            </div>
                            <div>
                                <label class="mb-1 block text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Priority</label>
                                <select name="priority" class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px]">
                                    @foreach ($priOpts as $k => $v)
                                        <option value="{{ $k }}" @selected(old('priority', $j->priority ?? 'normal') === $k)>{{ $v }}</option>
                                    @endforeach
                                </select>
                            </div>
                            @if (($j->status ?? '') !== 'Completed' && empty($j->checkout_confirmed))
                                <div class="rounded-xl border border-violet-500/20 bg-violet-500/5 p-4">
                                    <div class="text-[11px] font-bold uppercase tracking-wide text-[var(--muted)]">Credentials</div>
                                    <div class="mt-3 grid gap-3 sm:grid-cols-2">
                                        <div>
                                            <label class="mb-1 block text-[10px] font-semibold text-[var(--muted)]">Username</label>
                                            <input type="text" name="customer_username" autocomplete="off" value="{{ old('customer_username', $j->customer_username ?? '') }}" class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2 text-[13px]">
                                        </div>
                                        <div>
                                            <label class="mb-1 block text-[10px] font-semibold text-[var(--muted)]">Password</label>
                                            <input type="password" name="customer_password" autocomplete="new-password" placeholder="Enter to update" class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2 text-[13px]">
                                        </div>
                                    </div>
                                    <p class="mt-2 text-[10px] text-[var(--muted)]">Stored encrypted. Leave password blank to keep existing.</p>
                                </div>
                            @endif
                            <button type="submit" class="w-full min-h-[44px] rounded-xl bg-gradient-to-r from-violet-600 to-[var(--accent)] py-3 text-[14px] font-bold text-white">Save changes</button>
                        </form>
                    </div>
                </section>

                {{-- Intake --}}
                @php
                    $hasIntake = ! empty($j->intake_snap_path);
                    $showIntakeUpload = ! $hasIntake && ($j->status ?? '') !== 'Completed';
                @endphp
                @if ($showIntakeUpload || $hasIntake)
                    <section class="overflow-hidden rounded-2xl border border-[var(--border)] bg-[var(--surface)] shadow-sm">
                        <div class="flex items-center gap-3 border-b border-[var(--border)] px-5 py-4">
                            <span class="flex h-9 w-9 items-center justify-center text-[var(--muted)]" aria-hidden="true"><x-flowos-icon name="package" class="h-5 w-5" /></span>
                            <div class="flex-1">
                                <h2 class="text-[14px] font-bold text-[var(--text)]">Intake snap</h2>
                                <p class="text-[11px] text-[var(--muted)]">Package photo (laptop + bag + charger)</p>
                            </div>
                            @if ($hasIntake)
                                <span class="text-[11px] font-bold text-emerald-400">✓</span>
                            @endif
                        </div>
                        <div class="p-5">
                            @if ($hasIntake)
                                <a href="{{ $assetUrl($j->intake_snap_path) }}" target="_blank" class="block overflow-hidden rounded-xl border border-[var(--border)]">
                                    <img src="{{ $assetUrl($j->intake_snap_path) }}" alt="Intake" class="h-auto w-full max-h-64 object-contain">
                                </a>
                            @else
                                <form method="post" action="{{ route('employee.jobs.update', $j->id) }}" enctype="multipart/form-data" class="space-y-3">
                                    @csrf
                                    <input type="hidden" name="action" value="intake_upload">
                                    <label class="flex cursor-pointer flex-col items-center rounded-xl border-2 border-dashed border-[var(--border)] bg-[var(--surface2)] px-4 py-8 text-center transition hover:border-[var(--accent)]">
                                        <span class="text-2xl">📷</span>
                                        <span class="mt-2 text-[13px] font-semibold text-[var(--muted)]">Choose intake photo</span>
                                        <input type="file" name="intake_snap" accept=".jpg,.jpeg,.png,.gif,.webp" class="sr-only" onchange="this.form.querySelector('[data-intake-name]')?.textContent = this.files[0] ? this.files[0].name : ''">
                                    </label>
                                    <p class="text-center text-[12px] text-emerald-400" data-intake-name></p>
                                    <button type="submit" class="w-full rounded-xl bg-violet-600 py-2.5 text-[13px] font-bold text-white">Upload</button>
                                </form>
                            @endif
                        </div>
                    </section>
                @endif

                {{-- Photo upload --}}
                <section class="overflow-hidden rounded-2xl border border-[var(--border)] bg-[var(--surface)] shadow-sm">
                    <div class="flex items-center gap-3 border-b border-[var(--border)] px-5 py-4">
                        <span class="text-lg" aria-hidden="true">📷</span>
                        <div>
                            <h2 class="text-[14px] font-bold text-[var(--text)]">Upload photo / PDF</h2>
                            <p class="text-[11px] text-[var(--muted)]">Max 5MB</p>
                        </div>
                    </div>
                    <div class="p-5">
                        <form method="post" action="{{ route('employee.jobs.update', $j->id) }}" enctype="multipart/form-data" class="space-y-4">
                            @csrf
                            <input type="hidden" name="action" value="upload_photo">
                            <div
                                id="uploadZone"
                                role="button"
                                tabindex="0"
                                class="cursor-pointer rounded-xl border-2 border-dashed border-[var(--border)] bg-[var(--surface2)] px-4 py-8 text-center transition hover:border-[var(--accent)]"
                                @click="document.getElementById('photoInput')?.click()"
                                @keydown.enter.prevent="document.getElementById('photoInput')?.click()"
                                @keydown.space.prevent="document.getElementById('photoInput')?.click()"
                                @dragover.prevent="$el.classList.add('border-violet-400/50')"
                                @dragleave.prevent="$el.classList.remove('border-violet-400/50')"
                                @drop.prevent="onPhotoDrop($event); $el.classList.remove('border-violet-400/50')"
                            >
                                <span class="text-2xl">📁</span>
                                <p class="mt-2 text-[13px] font-semibold text-[var(--muted)]">Click or drag file</p>
                                <p id="uploadFilename" class="mt-2 text-[12px] font-semibold text-emerald-400"></p>
                            </div>
                            <input id="photoInput" type="file" name="photo" accept=".jpg,.jpeg,.png,.gif,.webp,.pdf" class="hidden" onchange="document.getElementById('uploadZone')?.classList.add('border-emerald-500/50'); document.getElementById('uploadFilename').textContent = this.files[0] ? '✓ ' + this.files[0].name : ''">
                            <div>
                                <label class="mb-1 block text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Caption (optional)</label>
                                <input type="text" name="caption" class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px]">
                            </div>
                            <button type="submit" class="w-full rounded-xl bg-violet-600 py-2.5 text-[13px] font-bold text-white">Upload</button>
                        </form>

                        @if (! empty($photos))
                            <div class="mt-6 border-t border-[var(--border)] pt-4">
                                <div class="mb-3 text-[11px] font-bold uppercase tracking-wide text-[var(--muted)]">Uploaded ({{ count($photos) }})</div>
                                <div class="grid grid-cols-2 gap-2">
                                    @foreach ($photos as $p)
                                        @php $ext = strtolower(pathinfo((string) ($p->file_path ?? ''), PATHINFO_EXTENSION)); @endphp
                                        <div class="overflow-hidden rounded-lg border border-[var(--border)]">
                                            @if (in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp'], true))
                                                <a href="{{ $assetUrl($p->file_path ?? '') }}" target="_blank">
                                                    <img src="{{ $assetUrl($p->file_path ?? '') }}" alt="" class="h-20 w-full object-cover">
                                                </a>
                                            @else
                                                <a href="{{ $assetUrl($p->file_path ?? '') }}" target="_blank" class="flex h-20 items-center justify-center bg-red-500/10 text-2xl">📄</a>
                                            @endif
                                            @if (! empty($p->caption))
                                                <div class="px-2 py-1 text-[10px] text-[var(--muted)]">{{ $p->caption }}</div>
                                            @endif
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        @endif
                    </div>
                </section>

                {{-- Smart notes --}}
                <section id="notes" class="overflow-hidden rounded-2xl border border-[var(--border)] bg-[var(--surface)] shadow-sm">
                    <div class="flex items-center gap-3 border-b border-[var(--border)] px-5 py-4">
                        <span class="text-lg" aria-hidden="true">📌</span>
                        <div>
                            <h2 class="text-[14px] font-bold text-[var(--text)]">Smart notes</h2>
                            <p class="text-[11px] text-[var(--muted)]">By category</p>
                        </div>
                    </div>
                    <div class="p-5">
                        <div class="flex flex-wrap gap-2">
                            @foreach (['customer' => 'Customer', 'parts' => 'Parts', 'followup' => 'Follow up', 'payment' => 'Payment', 'access' => 'Access'] as $t => $label)
                                <button
                                    type="button"
                                    class="rounded-lg border px-3 py-1.5 text-[11px] font-semibold transition"
                                    :class="smartNoteType === '{{ $t }}' ? 'border-[var(--accent)] bg-[var(--accent)]/15 text-[var(--accent)]' : 'border-[var(--border)] bg-[var(--surface2)] text-[var(--muted)]'"
                                    @click="smartNoteType = '{{ $t }}'"
                                >{{ $label }}</button>
                            @endforeach
                        </div>
                        <textarea
                            x-model="smartNoteText"
                            rows="3"
                            class="mt-3 w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px] text-[var(--text)] outline-none focus:border-[var(--accent)] focus:ring-2 focus:ring-[var(--accent-bg)]"
                            placeholder="Add a note…"
                        ></textarea>
                        <div class="mt-3 flex flex-wrap gap-2">
                            <button type="button" class="min-h-[40px] rounded-xl bg-gradient-to-r from-violet-600 to-[var(--accent)] px-4 py-2 text-[12px] font-bold text-white disabled:opacity-50" :disabled="smartNoteBusy" @click="saveSmartNote()">Save note</button>
                            <button type="button" class="inline-flex min-h-[40px] items-center justify-center gap-2 rounded-xl border border-[var(--border)] px-4 py-2 text-[12px] font-semibold text-[var(--text)] disabled:opacity-50" :disabled="aiBusy" @click="aiSuggest()"><x-flowos-icon name="sparkles" class="h-4 w-4 text-[var(--muted)]" /> AI suggest</button>
                        </div>
                        <div
                            x-ref="notesList"
                            class="flowos-timeline-list flowos-timeline-list--scroll flowos-timeline-list--inset mt-4 max-h-72"
                            @click="onResolveNoteClick($event)"
                        >
                            @forelse ($jobNotes as $jn)
                                @include('employee.jobs.partials.smart-note-item', ['jn' => $jn])
                            @empty
                                <div class="px-4 py-8 text-center text-[13px] text-[var(--muted)]" data-empty-notes>No smart notes yet.</div>
                            @endforelse
                        </div>
                    </div>
                </section>
            </div>

            {{-- Right column --}}
            <div class="space-y-6">
                <section class="overflow-hidden rounded-2xl border border-[var(--border)] bg-[var(--surface)] shadow-sm">
                    <div class="flex items-center gap-3 border-b border-[var(--border)] px-5 py-4">
                        <span class="flex h-9 w-9 items-center justify-center text-[var(--muted)]" aria-hidden="true"><x-flowos-icon name="pen-line" class="h-5 w-5" /></span>
                        <div>
                            <h2 class="text-[14px] font-bold text-[var(--text)]">Timeline note</h2>
                            <p class="text-[11px] text-[var(--muted)]">Visible to admin</p>
                        </div>
                    </div>
                    <div class="p-5">
                        <form method="post" action="{{ route('employee.jobs.update', $j->id) }}" class="space-y-3">
                            @csrf
                            <input type="hidden" name="action" value="add_note">
                            <textarea name="note" required rows="3" class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px]" placeholder="What happened?"></textarea>
                            <button type="submit" class="w-full rounded-xl bg-zinc-700 py-2.5 text-[13px] font-bold text-white">Add to timeline</button>
                        </form>
                    </div>
                </section>

                <section class="overflow-hidden rounded-2xl border border-[var(--border)] bg-[var(--surface)] shadow-sm">
                    <div class="flex items-center gap-3 border-b border-[var(--border)] px-5 py-4">
                        <span class="flex h-9 w-9 items-center justify-center text-[var(--muted)]" aria-hidden="true"><x-flowos-icon name="clipboard" class="h-5 w-5" /></span>
                        <div>
                            <h2 class="text-[14px] font-bold text-[var(--text)]">Timeline</h2>
                            <p class="text-[11px] text-[var(--muted)]">{{ count($timeline) }} entries</p>
                        </div>
                    </div>
                    <div class="p-4">
                        @if (empty($timeline))
                            <p class="text-center text-[13px] text-[var(--muted)]">No timeline entries yet.</p>
                        @else
                            <div class="flowos-timeline-list">
                                @foreach ($timeline as $tl)
                                    @php
                                        $et = (string) ($tl->entry_type ?? 'note');
                                        $tc = $tlUi[$et] ?? $tlUi['note'];
                                    @endphp
                                    <div class="flowos-timeline-entry flowos-timeline-entry--row">
                                        <div class="flowos-timeline-entry__icon flex h-8 w-8 shrink-0 items-center justify-center rounded-full border {{ $tc['ring'] }} bg-[var(--surface2)] text-[var(--muted)]">
                                            <x-flowos-icon :name="$tc['icon']" class="h-4 w-4" />
                                        </div>
                                        <div class="flowos-timeline-entry__body">
                                            <div class="flowos-timeline-entry__text flowos-timeline-entry__text--primary whitespace-pre-wrap leading-relaxed">{{ $tl->update_text }}</div>
                                            @if (! empty($tl->file_path))
                                                @php $ext2 = strtolower(pathinfo((string) $tl->file_path, PATHINFO_EXTENSION)); @endphp
                                                @if (in_array($ext2, ['jpg', 'jpeg', 'png', 'gif', 'webp'], true))
                                                    <a href="{{ $assetUrl($tl->file_path) }}" target="_blank" class="mt-2 block overflow-hidden rounded-lg border border-[var(--border)]">
                                                        <img src="{{ $assetUrl($tl->file_path) }}" alt="" class="max-h-40 w-full object-cover">
                                                    </a>
                                                @else
                                                    <a href="{{ $assetUrl($tl->file_path) }}" target="_blank" class="mt-2 inline-block text-[12px] font-semibold text-[var(--accent)]">View file</a>
                                                @endif
                                            @endif
                                            <div class="flowos-timeline-entry__meta mt-2 flex flex-wrap gap-2 text-[11px]">
                                                <span>{{ $tl->emp_name ?? '—' }}</span>
                                                <span>·</span>
                                                <span>{{ \Illuminate\Support\Carbon::parse($tl->created_at)->format('d M · h:i A') }}</span>
                                            </div>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    </div>
                </section>
            </div>
        </div>
    </div>
@endsection
