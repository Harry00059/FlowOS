<form method="POST" action="{{ route('logout') }}" class="{{ $formClass }}">
    @csrf
    <button type="submit" {{ $attributes->merge(['class' => $base]) }}>
        {{ $slot }}
    </button>
</form>
