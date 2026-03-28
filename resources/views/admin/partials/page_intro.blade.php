<div class="admin-page-intro">
    @if (! empty($segments ?? []))
        @include('admin.partials.breadcrumb', ['segments' => $segments])
    @endif
    @include('admin.partials.page_heading', ['title' => $title ?? '', 'subtitle' => $subtitle ?? null])
</div>
