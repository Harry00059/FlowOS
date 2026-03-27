@props([
    'title' => 'Nothing here yet',
    'description' => null,
])

<div {{ $attributes->merge(['class' => 'rounded-xl border border-dashed border-gray-600/80 bg-gray-900/40 px-6 py-12 text-center']) }}>
    <p class="text-base font-semibold text-gray-200">{{ $title }}</p>
    @if ($description)
        <p class="mt-2 text-sm text-gray-500">{{ $description }}</p>
    @endif
    @if (! $slot->isEmpty())
        <div class="mt-6 flex flex-wrap justify-center gap-2">
            {{ $slot }}
        </div>
    @endif
</div>
