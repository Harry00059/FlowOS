<div class="flex items-start gap-3">
    <input
        type="checkbox"
        name="{{ $name }}"
        id="{{ $fieldId }}"
        value="{{ $value }}"
        @checked($checked)
        {{ $attributes->except('id')->merge([
            'class' =>
                'mt-0.5 h-[18px] w-[18px] shrink-0 rounded border-[var(--border)] bg-[var(--surface2)] text-[var(--accent)] accent-[var(--accent)] focus:ring-2 focus:ring-[var(--accent-bg)]',
        ]) }}
    />
    @if ($label)
        <label for="{{ $fieldId }}" class="cursor-pointer text-[13px] font-semibold leading-snug text-[var(--text)]">{{ $label }}</label>
    @endif
</div>
