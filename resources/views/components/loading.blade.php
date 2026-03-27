@props([
    'label' => 'Loading…',
])

<div {{ $attributes->merge(['class' => 'flex flex-col items-center justify-center gap-3 py-12 text-sm text-gray-400']) }} role="status" aria-busy="true">
    <span class="inline-block h-8 w-8 animate-spin rounded-full border-2 border-gray-600 border-t-indigo-400" aria-hidden="true"></span>
    <span>{{ $label }}</span>
</div>
