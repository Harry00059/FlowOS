@props([
    'label' => null,
    'name',
    'type' => 'text',
    'error' => null,
    'hint' => null,
    'hintClass' => 'text-[11px] text-[var(--muted)]',
])

@php
    $id = $attributes->get('id') ?? ($name.'_'.uniqid());
    $errorId = $id.'_error';
@endphp

<div class="flex flex-col gap-1.5">
    @if ($label)
        <label for="{{ $id }}" class="text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">{{ $label }}</label>
    @endif
    <input
        type="{{ $type }}"
        name="{{ $name }}"
        id="{{ $id }}"
        @if ($error) aria-invalid="true" aria-describedby="{{ $errorId }}" @endif
        {{ $attributes->merge([
            'class' =>
                'min-h-11 w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2 text-[13px] text-[var(--text)] placeholder:text-[var(--muted)] focus:border-[var(--accent)] focus:outline-none focus:ring-2 focus:ring-[var(--accent-bg)]',
        ]) }}
    />
    @if ($hint)
        <p class="{{ $hintClass }}">{{ $hint }}</p>
    @endif
    @if ($error)
        <p id="{{ $errorId }}" class="text-xs font-medium text-red-400" role="alert">{{ $error }}</p>
    @endif
</div>
