@if (session('success'))
    <div
        class="settings-lab__flash settings-lab__flash--ok rounded-xl border border-emerald-500/35 bg-emerald-500/10 px-4 py-3.5 text-[0.9375rem] leading-relaxed text-emerald-100"
        role="status"
    >
        {{ session('success') }}
    </div>
@endif

@if (session('error'))
    <div
        class="settings-lab__flash settings-lab__flash--err rounded-xl border border-red-500/35 bg-red-500/10 px-4 py-3.5 text-[0.9375rem] leading-relaxed text-red-100"
        role="alert"
    >
        {{ session('error') }}
    </div>
@endif

@if ($errors->any())
    <div
        class="settings-lab__flash rounded-xl border border-amber-500/35 bg-amber-500/10 px-4 py-3.5 text-[0.9375rem] leading-relaxed text-amber-50"
        role="alert"
    >
        <p class="font-semibold">Please fix the following:</p>
        <ul class="mt-2 list-inside list-disc space-y-1">
            @foreach ($errors->all() as $err)
                <li>{{ $err }}</li>
            @endforeach
        </ul>
    </div>
@endif
