{{--
  Wrap with Alpine, e.g. <div x-data="{ open: false }"> … <x-modal x-show="open" @keydown.escape.window="open = false"> … </x-modal> </div>
  Backdrop click sets `open = false` on the parent scope.
--}}
@props([
    'title' => null,
])

<div
    {{ $attributes->merge([
        'class' => 'fixed inset-0 z-[200] flex items-center justify-center p-4 sm:p-6',
        'role' => 'dialog',
        'aria-modal' => 'true',
    ]) }}
    x-cloak
    x-transition.opacity
>
    <div
        class="absolute inset-0 bg-black/60 backdrop-blur-sm"
        @click="open = false"
        aria-hidden="true"
    ></div>
    <div
        class="relative z-10 w-full max-w-lg rounded-xl border border-gray-700 bg-gray-800 p-6 shadow-2xl"
        @click.stop
    >
        @if ($title)
            <h2 class="mb-4 text-base font-semibold tracking-tight text-gray-100">{{ $title }}</h2>
        @endif
        {{ $slot }}
    </div>
</div>
