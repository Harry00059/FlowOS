@php
    /** @var list<array{label: string, url?: string|null}> $segments */
    $segments = $segments ?? [];
    $breadcrumbRootUrl = $breadcrumbRootUrl ?? route('admin.dashboard');
    $breadcrumbRootLabel = $breadcrumbRootLabel ?? 'Dashboard';
@endphp
<nav class="admin-breadcrumb" aria-label="Breadcrumb">
    <a href="{{ $breadcrumbRootUrl }}">{{ $breadcrumbRootLabel }}</a>
    @foreach ($segments as $seg)
        <span class="admin-bc-sep">›</span>
        @if (! empty($seg['url']))
            <a href="{{ $seg['url'] }}">{{ $seg['label'] }}</a>
        @else
            <span>{{ $seg['label'] }}</span>
        @endif
    @endforeach
</nav>
