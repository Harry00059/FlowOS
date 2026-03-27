@props([
    'variant' => 'sidebar',
])

@php
    $base = match ($variant) {
        'topbar' => 'admin-tb-btn',
        'mobile' => 'mob-nav-item',
        'hr' => 'hr-sb-logout',
        default => 'admin-nav-link no-transition',
    };
    $formClass = $variant === 'topbar'
        ? 'logout-form-inline logout-form-inline--inline'
        : 'logout-form-inline';
@endphp

<form method="POST" action="{{ route('logout') }}" class="{{ $formClass }}">
    @csrf
    <button type="submit" {{ $attributes->merge(['class' => $base]) }}>
        {{ $slot }}
    </button>
</form>
