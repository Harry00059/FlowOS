@if ($paginator->hasPages())
    <nav class="flowos-pagination" aria-label="Pagination">
        <div class="flowos-pagination__group" role="group">
            @if ($paginator->onFirstPage())
                <span
                    class="flowos-pagination__edge flowos-pagination__edge--prev flowos-pagination__edge--disabled"
                    aria-disabled="true"
                    title="{{ __('pagination.previous') }}"
                >
                    <svg class="flowos-pagination__icon" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" width="24" height="24" fill="none" viewBox="0 0 24 24">
                        <path stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m15 19-7-7 7-7"/>
                    </svg>
                </span>
            @else
                <a
                    href="{{ $paginator->previousPageUrl() }}"
                    rel="prev"
                    class="flowos-pagination__edge flowos-pagination__edge--prev"
                    title="{{ __('pagination.previous') }}"
                    aria-label="{{ __('pagination.previous') }}"
                >
                    <svg class="flowos-pagination__icon" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" width="24" height="24" fill="none" viewBox="0 0 24 24">
                        <path stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m15 19-7-7 7-7"/>
                    </svg>
                </a>
            @endif

            <span class="flowos-pagination__status">
                {{ $paginator->currentPage() }} of {{ $paginator->lastPage() }}
            </span>

            @if ($paginator->hasMorePages())
                <a
                    href="{{ $paginator->nextPageUrl() }}"
                    rel="next"
                    class="flowos-pagination__edge flowos-pagination__edge--next"
                    title="{{ __('pagination.next') }}"
                    aria-label="{{ __('pagination.next') }}"
                >
                    <svg class="flowos-pagination__icon" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" width="24" height="24" fill="none" viewBox="0 0 24 24">
                        <path stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m9 5 7 7-7 7"/>
                    </svg>
                </a>
            @else
                <span
                    class="flowos-pagination__edge flowos-pagination__edge--next flowos-pagination__edge--disabled"
                    aria-disabled="true"
                    title="{{ __('pagination.next') }}"
                >
                    <svg class="flowos-pagination__icon" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" width="24" height="24" fill="none" viewBox="0 0 24 24">
                        <path stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m9 5 7 7-7 7"/>
                    </svg>
                </span>
            @endif
        </div>
    </nav>
@endif
