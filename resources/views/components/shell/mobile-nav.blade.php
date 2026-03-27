@props([
    'items' => [],
])

<nav class="mobile-bottom-nav" aria-label="Primary" data-shell-mobile-nav>
    @foreach ($items as $row)
        @if (($row['type'] ?? 'link') === 'logout')
            <x-logout-button variant="mobile">
                <x-shell.mob-nav-icon :name="$row['icon'] ?? 'logout'" />
                {{ $row['label'] ?? 'Out' }}
            </x-logout-button>
        @else
            <a
                href="{{ $row['href'] ?? '#' }}"
                class="mob-nav-item {{ ! empty($row['active']) ? 'active' : '' }}"
            >
                <x-shell.mob-nav-icon :name="$row['icon'] ?? 'home'" />
                {{ $row['label'] ?? '' }}
            </a>
        @endif
    @endforeach
</nav>
