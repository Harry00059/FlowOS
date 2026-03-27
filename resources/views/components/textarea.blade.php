@props([
    'label' => null,
    'name',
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
    <textarea
        name="{{ $name }}"
        id="{{ $id }}"
        @if ($error) aria-invalid="true" aria-describedby="{{ $errorId }}" @endif
        {{ $attributes->merge([
            'class' =>
                'min-h-[120px] w-full resize-y rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px] leading-relaxed text-[var(--text)] placeholder:text-[var(--muted)] focus:border-[var(--accent)] focus:outline-none focus:ring-2 focus:ring-[var(--accent-bg)]',
        ]) }}
    >{{ $slot }}</textarea>
    @if ($hint)
        <p class="{{ $hintClass }}">{{ $hint }}</p>
    @endif
    @if ($error)
        <p id="{{ $errorId }}" class="text-xs font-medium text-red-400" role="alert">{{ $error }}</p>
    @endif
</div>
