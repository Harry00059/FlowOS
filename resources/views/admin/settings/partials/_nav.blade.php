@php
    $items = [
        'company' => ['label' => 'Company', 'icon' => 'building'],
        'tax' => ['label' => 'GST & invoices', 'icon' => 'file-text'],
        'banking' => ['label' => 'Bank & UPI', 'icon' => 'landmark'],
        'appearance' => ['label' => 'Footer', 'icon' => 'pen-line'],
    ];
@endphp
<nav class="settings-lab__nav" aria-label="Settings sections">
    <p class="settings-lab__nav-label">Workspace</p>
    <ul class="settings-lab__nav-list">
        @foreach ($items as $key => $meta)
            <li>
                <a
                    href="{{ route('admin.settings.show', $key) }}"
                    title="{{ $meta['label'] }}"
                    @class([
                        'settings-lab__nav-link',
                        'settings-lab__nav-link--active' => ($current ?? '') === $key,
                    ])
                >
                    <span class="settings-lab__nav-ico" aria-hidden="true">
                        <x-flowos-icon :name="$meta['icon']" class="h-5 w-5" />
                    </span>
                    <span class="settings-lab__nav-text">{{ $meta['label'] }}</span>
                </a>
            </li>
        @endforeach
    </ul>
    <div class="settings-lab__nav-divider"></div>
    <p class="settings-lab__nav-label">Tools</p>
    <ul class="settings-lab__nav-list">
        <li>
            <a href="{{ route('admin.settings.invoice-numbers.edit') }}" class="settings-lab__nav-link settings-lab__nav-link--tool" title="Invoice numbers">
                <span class="settings-lab__nav-ico" aria-hidden="true">
                    <x-flowos-icon name="circle-dot" class="h-5 w-5" />
                </span>
                <span class="settings-lab__nav-text">Invoice numbers</span>
            </a>
        </li>
        <li>
            <a href="{{ route('admin.cp-rates.edit') }}" class="settings-lab__nav-link settings-lab__nav-link--tool" title="CP rate card">
                <span class="settings-lab__nav-ico text-violet-400/90" aria-hidden="true">
                    <x-flowos-icon name="sparkles" class="h-5 w-5" />
                </span>
                <span class="settings-lab__nav-text">CP rate card</span>
            </a>
        </li>
    </ul>
    @if (request()->routeIs('admin.settings.index'))
        <span class="settings-lab__nav-back settings-lab__nav-back--here">Overview · you are here</span>
    @else
        <a href="{{ route('admin.settings.index') }}" class="settings-lab__nav-back">← Overview</a>
    @endif
</nav>
