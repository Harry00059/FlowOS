<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full font-sans antialiased">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title data-inertia>{{ config('app.name', 'SST Ventures OS') }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <script src="{{ asset('assets/js/theme-init.js') }}"></script>
    <script>document.documentElement.setAttribute('data-theme','dark');</script>
    @vite(['resources/css/app.css', 'resources/js/inertia-app.js'])
    @inertiaHead
</head>
<body class="app-shell flex min-h-dvh flex-col bg-[var(--bg)] font-sans antialiased text-[var(--text)]" data-sidebar="expanded" data-density="default" data-mobile-sidebar="closed">
@inertia
</body>
</html>
