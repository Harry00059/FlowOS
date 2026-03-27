@props([
    'title',
    'subtitle' => null,
])

<header {{ $attributes->merge(['class' => 'flex flex-wrap items-start justify-between gap-6']) }}>
    <div class="min-w-0 space-y-1">
        <h1 class="text-xl font-bold tracking-tight text-[var(--text)]">{{ $title }}</h1>
        @if ($subtitle)
            <p class="max-w-3xl text-[13px] leading-relaxed text-[var(--muted)]">{{ $subtitle }}</p>
        @endif
    </div>
    @isset($actions)
        <div class="flex flex-shrink-0 flex-wrap items-center gap-3">
            {{ $actions }}
        </div>
    @endisset
</header>
