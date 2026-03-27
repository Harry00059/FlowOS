@extends('layouts.shell', [
    'shellSidebarData' => $shellSidebarData ?? [],
    'mobileNavActive' => $mobileNavActive ?? 'dashboard',
])

@section('title', 'Change Password — SST Ventures OS')

@section('content')
    <x-page narrow>
        @if (! $isHr)
            @include('admin.partials.breadcrumb', ['segments' => [['label' => 'Account'], ['label' => 'Change password']]])
        @endif

        <div class="mx-auto w-full max-w-[420px] space-y-5">
            <x-page-header
                title="Change password"
                :subtitle="$isHr ? 'Update your login password.' : 'Use a strong password (8+ characters, letters and a number or symbol.)'"
            >
                <x-slot name="actions">
                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-[var(--border)] bg-[var(--surface2)] text-[var(--muted)]">
                        <x-flowos-icon name="lock" class="h-5 w-5" />
                    </span>
                </x-slot>
            </x-page-header>

            @if (session('status'))
                <div
                    class="rounded-lg border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-[13px] text-emerald-200"
                    role="status"
                >
                    {{ session('status') }}
                </div>
            @endif

            <x-card>
                <form method="POST" action="{{ route('account.password.update') }}" class="space-y-4">
                    @csrf
                    <x-input
                        label="Current password"
                        name="current_password"
                        type="password"
                        required
                        autocomplete="current-password"
                        :error="$errors->first('current_password')"
                    />
                    <x-input
                        label="New password"
                        name="password"
                        type="password"
                        required
                        autocomplete="new-password"
                        :error="$errors->first('password')"
                    />
                    <x-input
                        label="Confirm new password"
                        name="password_confirmation"
                        type="password"
                        required
                        autocomplete="new-password"
                    />
                    <x-button type="submit" variant="primary" class="w-full justify-center py-2.5">
                        Save password
                    </x-button>
                </form>
            </x-card>
        </div>
    </x-page>
@endsection
