@props([
    'id' => 'flowos-toast-host',
])

<div
    id="{{ $id }}"
    class="pointer-events-none fixed bottom-20 left-0 right-0 z-[300] flex flex-col items-center gap-2 px-4 sm:bottom-8"
    role="status"
    aria-live="polite"
    aria-atomic="true"
    {{ $attributes }}
>
    {{ $slot }}
</div>
