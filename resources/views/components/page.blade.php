@props([
    'narrow' => false,
    'fullWidth' => false,
])

@php
    $max = $fullWidth
        ? 'max-w-none'
        : ($narrow ? 'max-w-4xl' : 'max-w-7xl');
@endphp

<div {{ $attributes->merge(['class' => 'mx-auto w-full '.$max.' space-y-6 px-6 py-6']) }}>
    {{ $slot }}
</div>
