@extends('layouts.shell', ['mobileNavActive' => 'employees'])

@section('title', 'Password reset requests — SST Ventures OS')

@section('content')
    <x-page>
        @include('admin.partials.breadcrumb', ['segments' => [
            ['label' => 'Password reset requests'],
        ]])

        <x-page-header
            title="Password reset requests"
            subtitle="Employees who asked for a manual reset. Reset their password on the Employees page, then mark the row resolved."
        />

        @if (session('success'))
            <x-card class="border-emerald-500/35 bg-emerald-500/10">
                <p class="text-sm text-emerald-200" role="status">{{ session('success') }}</p>
            </x-card>
        @endif
        @if (session('error'))
            <x-card class="border-red-500/35 bg-red-500/10">
                <p class="text-sm text-red-200" role="status">{{ session('error') }}</p>
            </x-card>
        @endif

        <div class="flowos-data-table">
            @if ($requests->isEmpty())
                <p class="p-6 text-sm text-[var(--muted)]">No pending password reset requests.</p>
            @else
                <div class="flowos-data-table__scroll">
                    <table class="w-full border-collapse text-[13px]">
                        <thead>
                            <tr class="border-b border-[var(--border)] bg-[var(--surface2)] text-left">
                                <th class="whitespace-nowrap px-4 py-3 font-semibold text-[var(--muted)]">Requested</th>
                                <th class="px-4 py-3 font-semibold text-[var(--muted)]">Employee</th>
                                <th class="px-4 py-3 font-semibold text-[var(--muted)]">Identifier used</th>
                                <th class="px-4 py-3 font-semibold text-[var(--muted)]">IP</th>
                                <th class="w-px px-4 py-3 font-semibold text-[var(--muted)]"></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($requests as $row)
                                @php
                                    $emp = $row->employee;
                                    $name = $emp?->name ?? '—';
                                    $username = $emp?->username ?? '—';
                                @endphp
                                <tr class="border-t border-[var(--border)]">
                                    <td class="whitespace-nowrap px-4 py-3 text-[var(--muted)]">
                                        {{ $row->created_at?->timezone(config('app.timezone'))->format('d M Y, H:i') ?? '—' }}
                                    </td>
                                    <td class="px-4 py-3">
                                        <strong class="text-[var(--text)]">{{ $name }}</strong>
                                        <span class="text-[var(--muted)]"> · {{ '@'.$username }}</span>
                                    </td>
                                    <td class="max-w-[220px] break-words px-4 py-3 text-[var(--text)]">{{ $row->identifier_used }}</td>
                                    <td class="px-4 py-3 font-mono text-xs text-[var(--muted)]">{{ $row->ip_address ?? '—' }}</td>
                                    <td class="px-4 py-3">
                                        <form
                                            method="POST"
                                            action="{{ route('admin.password-reset-requests.resolve', $row) }}"
                                            class="inline"
                                            onsubmit="return confirm('Mark this request as resolved after you have reset the password?');"
                                        >
                                            @csrf
                                            <x-button type="submit" variant="primary" class="px-3.5 py-2 text-xs">
                                                Mark resolved
                                            </x-button>
                                        </form>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        <x-card>
            <p class="text-sm text-[var(--muted)]">
                <a href="{{ route('admin.employees.index') }}" class="font-semibold text-[var(--accent)] hover:underline">Open Employees</a>
                to set a new password for a team member.
            </p>
        </x-card>
    </x-page>
@endsection
