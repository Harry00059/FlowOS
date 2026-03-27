@extends('layouts.shell', ['mobileNavActive' => 'dashboard'])

@section('title', 'HR — FlowOS')

@section('content')
    <x-page narrow>
        <div class="mx-auto w-full max-w-2xl space-y-6">
            <x-card>
                <div class="flex flex-wrap items-start gap-4">
                    <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl border border-[var(--border)] bg-[var(--surface2)] text-[var(--muted)]">
                        <x-flowos-icon name="user" class="h-6 w-6" />
                    </span>
                    <div class="min-w-0 flex-1">
                        <h1 class="admin-page-title">HR workspace</h1>
                        <p class="admin-page-sub mt-2">
                            Signed in as <strong class="text-[var(--text)]">{{ auth()->user()->name }}</strong>
                        </p>
                        <p class="mt-4 text-[13px] leading-relaxed text-[var(--muted)]">
                            Onboard team members, keep credentials current, and point people to password help when needed.
                        </p>
                    </div>
                </div>
            </x-card>

            <div class="grid gap-3 sm:grid-cols-2">
                <a
                    href="{{ route('admin.employees.index') }}"
                    class="group flex items-start gap-3 rounded-xl border border-[var(--border)] bg-[var(--surface)] p-4 no-underline transition hover:border-[var(--accent-border)] hover:bg-[var(--accent-bg)]/30"
                >
                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-violet-500/15 text-violet-300">
                        <x-flowos-icon name="inbox" class="h-5 w-5 text-violet-300" />
                    </span>
                    <div>
                        <div class="text-[14px] font-bold text-[var(--text)] group-hover:text-[var(--accent)]">Employees</div>
                        <div class="mt-0.5 text-[12px] text-[var(--muted)]">Add users &amp; roles</div>
                    </div>
                </a>
                <a
                    href="{{ route('account.password.edit') }}"
                    class="group flex items-start gap-3 rounded-xl border border-[var(--border)] bg-[var(--surface)] p-4 no-underline transition hover:border-[var(--accent-border)] hover:bg-[var(--accent-bg)]/30"
                >
                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-amber-500/15 text-amber-300">
                        <x-flowos-icon name="lock" class="h-5 w-5 text-amber-300" />
                    </span>
                    <div>
                        <div class="text-[14px] font-bold text-[var(--text)] group-hover:text-[var(--accent)]">Change password</div>
                        <div class="mt-0.5 text-[12px] text-[var(--muted)]">Account security</div>
                    </div>
                </a>
            </div>

            <x-card class="border-dashed border-[var(--border)] bg-[var(--surface2)]/40">
                <p class="text-[13px] leading-relaxed text-[var(--muted)]">
                    For manual password resets, employees can use “Forgot password” on the login page; you’ll see requests
                    on the Admin Employees screen when applicable.
                </p>
            </x-card>
        </div>
    </x-page>
@endsection
