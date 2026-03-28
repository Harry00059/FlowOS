<header class="admin-page-header">
    <h1 class="admin-page-title">{{ $title ?? '' }}</h1>
    @if (($subtitle ?? null))
        <p class="admin-page-sub">{{ $subtitle }}</p>
    @endif
</header>
