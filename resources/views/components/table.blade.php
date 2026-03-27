@props([
    'responsive' => true,
])

<div @class(['flowos-data-table w-full', $responsive ? '-mx-1' : ''])>
    <div class="flowos-data-table__scroll">
        <table {{ $attributes->merge(['class' => 'min-w-full border-collapse text-left text-sm']) }}>
            {{ $slot }}
        </table>
    </div>
</div>
