@php
    $jnIcons = ['customer' => '👤', 'parts' => '🔧', 'followup' => '🔔', 'payment' => '💰', 'access' => '🚪'];
    $resolved = (int) ($jn->is_resolved ?? 0);
    $nt = (string) ($jn->note_type ?? 'customer');
@endphp
<div
    class="bg-[var(--surface2)] px-4 py-3 {{ $resolved ? 'opacity-70' : '' }}"
    data-note-id="{{ $jn->id }}"
    data-resolved="{{ $resolved }}"
>
    <div class="flex items-start gap-2">
        <span>{{ $jnIcons[$nt] ?? '📝' }}</span>
        <span class="text-[10px] font-bold uppercase text-[var(--muted)]">{{ $nt }}</span>
        @if ($resolved)
            <span class="jn-resolved-badge ml-auto text-[10px] font-bold text-emerald-400">✓ Resolved</span>
        @else
            <button
                type="button"
                class="jn-resolve-btn ml-auto rounded-md border border-emerald-500/40 px-2 py-0.5 text-[10px] font-bold text-emerald-500"
            >Resolve</button>
        @endif
    </div>
    <p class="mt-2 whitespace-pre-wrap text-[13px] text-[var(--text)]">{{ $jn->note }}</p>
    <p class="mt-2 text-[11px] text-[var(--muted)]">{{ $jn->emp_name ?? '—' }} · {{ \Illuminate\Support\Carbon::parse($jn->created_at)->format('d M · h:i A') }}</p>
</div>
