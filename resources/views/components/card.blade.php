@props([
    'padding' => true,
    'flush' => false,
])

@php
    $pad = $flush ? '' : 'p-6';
@endphp

<div
    {{ $attributes->merge([
        'class' => 'rounded-xl border border-[var(--border)] bg-[var(--surface)] shadow-sm '.$pad,
    ]) }}
>
    {{ $slot }}
</div>
