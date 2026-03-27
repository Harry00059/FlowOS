@props([
    'title' => 'Something went wrong',
    'description' => null,
])

<div {{ $attributes->merge(['class' => 'rounded-xl border border-red-500/40 bg-red-500/10 px-6 py-8 text-center']) }} role="alert">
    <p class="text-base font-semibold text-red-200">{{ $title }}</p>
    @if ($description)
        <p class="mt-2 text-sm text-red-300/90">{{ $description }}</p>
    @endif
    @if (! $slot->isEmpty())
        <div class="mt-6 flex flex-wrap justify-center gap-2">
            {{ $slot }}
        </div>
    @endif
</div>
